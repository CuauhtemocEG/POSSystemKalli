<?php
/**
 * Cancellations — reglas únicas para cancelar productos y órdenes.
 *
 * Flujo de un producto:
 *   1. Un mesero solicita cancelar N unidades sin preparar → se crea un PIN
 *      (codigos_cancelacion) y esas unidades pasan a `pendiente_cancelacion`
 *      (la comandera deja de prepararlas).
 *   2. Un autorizador (administrador / quien tenga configuracion:editar):
 *        - autoriza con el PIN → pendiente → cancelado
 *        - rechaza            → pendiente vuelve a quedar disponible
 *      o el PIN expira (fecha_expiracion) → igual que rechazar.
 *   Las solicitudes siempre van con PIN; el PIN se puede escribir en
 *   Autorizaciones o directamente en la mesa.
 *   Excepción: el administrador puede quitar un producto completo en cualquier
 *   etapa sin PIN (removeItem), con motivo y registro en la bitácora.
 *
 * Toda acción queda en historial_ordenes. Los productos nunca se borran.
 *
 * Auditoría de una orden cancelada (sin columnas extra):
 *   - ordenes.cerrada_por_usuario_id / cerrada_en → quién y cuándo
 *   - ordenes.subtotal → importe que se dejó de cobrar al cancelar (total queda en 0)
 *   - historial_ordenes 'ORDEN_CANCELADA' → texto legible con el motivo
 *   - historial_ordenes 'ORDEN_CANCELADA_DETALLE' → foto JSON de cada producto
 *     antes de cancelar (cuánto ya estaba cancelado, preparado o esperando PIN)
 */

namespace POS\Orders;

use PDO;
use RuntimeException;
use Throwable;

final class Cancellations
{
    public const MAX_RAZON = 255;

    /** Acción de bitácora con la foto JSON de la orden al cancelarla (no se muestra como evento). */
    public const SNAPSHOT = 'ORDEN_CANCELADA_DETALLE';

    /**
     * Estado de una solicitud en codigos_cancelacion.usado (sin columnas nuevas):
     * 0 pendiente · 1 autorizada · 2 rechazada · 3 expirada · 4 cerrada por el administrador
     * (quitó el producto o canceló la orden). autorizado_por / fecha_autorizacion guardan
     * quién y cuándo la resolvió. Las solicitudes anteriores a este cambio quedaron todas
     * en 1; las que no tienen autorizado_por se identifican con la bitácora.
     */
    public const ST_PENDIENTE = 0;
    public const ST_AUTORIZADA = 1;
    public const ST_RECHAZADA = 2;
    public const ST_EXPIRADA = 3;
    public const ST_CERRADA = 4;

    public function __construct(private PDO $pdo)
    {
    }

    /** ¿Puede rechazar solicitudes y cancelar órdenes completas? (Ver el PIN: solo canSeePin) */
    public static function canAuthorize(): bool
    {
        if (!function_exists('getUserInfo')) {
            return false;
        }
        $rol = getUserInfo()['rol'] ?? '';
        return $rol === 'administrador' || (function_exists('hasPermission') && hasPermission('configuracion', 'editar'));
    }

    public static function cleanReason(?string $razon): string
    {
        $razon = trim(preg_replace('/\s+/u', ' ', (string)$razon));
        return mb_substr($razon, 0, self::MAX_RAZON);
    }

    // ------------------------------------------------------------------
    // Productos
    // ------------------------------------------------------------------

    /**
     * Solicita la cancelación de unidades sin preparar: genera un PIN y las aparta.
     * @return array{cantidad:int, producto:string, mesa:string, codigo_id:int, pin:string, minutos:int, orden_id:int}
     */
    public function request(int $userId, int $ordenId, int $opId, int $qty, string $razon, int $ttlSeconds = 600): array
    {
        if ($qty < 1) {
            throw new RuntimeException('La cantidad a cancelar debe ser al menos 1.');
        }
        if ($razon === '') {
            throw new RuntimeException('Indica el motivo de la cancelación.');
        }

        $this->expire();
        $this->pdo->beginTransaction();
        try {
            $item = $this->lockItem($ordenId, $opId);
            $libres = $item['cantidad'] - $item['preparado'] - $item['cancelado'] - $item['pendiente'];
            $maximo = $libres;

            if ($maximo <= 0) {
                throw new RuntimeException(
                    $item['pendiente'] > 0 ? 'Este producto ya tiene una cancelación esperando autorización.'
                    : ($item['preparado'] > 0 ? 'Las unidades ya están preparadas y no se pueden cancelar.'
                    : 'No hay unidades disponibles para cancelar.')
                );
            }
            if ($qty > $maximo) {
                throw new RuntimeException("Solo puedes cancelar {$maximo} unidad(es) de este producto.");
            }

            $pin = $this->newPin();
            $this->pdo->prepare('
                INSERT INTO codigos_cancelacion
                    (codigo, orden_id, producto_id, orden_producto_id, cantidad_solicitada, solicitado_por, razon, fecha_expiracion)
                VALUES (?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND))
            ')->execute([$pin, $ordenId, $item['producto_id'], $opId, $qty, $userId, $razon, max(60, $ttlSeconds)]);
            $codigoId = (int)$this->pdo->lastInsertId();

            $this->pdo->prepare('UPDATE orden_productos SET pendiente_cancelacion = COALESCE(pendiente_cancelacion, 0) + ? WHERE id = ?')
                ->execute([$qty, $opId]);
            $this->log($ordenId, 'SOLICITUD_CANCELACION', sprintf('Solicitó cancelar %d × %s. Motivo: %s', $qty, $item['nombre'], $razon), $userId);
            $this->pdo->commit();

            return [
                'cantidad' => $qty, 'producto' => $item['nombre'], 'mesa' => $item['mesa'],
                'codigo_id' => $codigoId, 'pin' => $pin, 'minutos' => (int)ceil(max(60, $ttlSeconds) / 60), 'orden_id' => $ordenId,
            ];
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    /** Autoriza una solicitud con su PIN (si se da $ordenId, el PIN debe ser de esa orden). */
    public function authorize(int $userId, string $pin, ?int $ordenId = null): array
    {
        if (!preg_match('/^\d{6}$/', $pin)) {
            throw new RuntimeException('El PIN debe tener 6 dígitos.');
        }
        $this->expire();
        $this->pdo->beginTransaction();
        try {
            $sql = 'SELECT * FROM codigos_cancelacion WHERE codigo = ? AND usado = 0 AND fecha_expiracion > NOW()';
            $args = [$pin];
            if ($ordenId) {
                $sql .= ' AND orden_id = ?';
                $args[] = $ordenId;
            }
            $st = $this->pdo->prepare($sql . ' LIMIT 1 FOR UPDATE');
            $st->execute($args);
            $code = $st->fetch(PDO::FETCH_ASSOC);
            if (!$code) {
                throw new RuntimeException($ordenId ? 'PIN incorrecto para esta mesa, ya usado o expirado.' : 'PIN inválido, ya usado o expirado.');
            }
            $res = $this->resolve($code, $userId, true, '');
            $this->pdo->commit();
            if (!empty($res['descartada'])) {
                throw new RuntimeException('La orden ya no está abierta; la solicitud se descartó.');
            }
            return $res;
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    /** Rechaza una solicitud pendiente (por id). */
    public function reject(int $userId, int $codigoId, string $motivo): array
    {
        $this->pdo->beginTransaction();
        try {
            $st = $this->pdo->prepare('SELECT * FROM codigos_cancelacion WHERE id = ? AND usado = 0 FOR UPDATE');
            $st->execute([$codigoId]);
            $code = $st->fetch(PDO::FETCH_ASSOC);
            if (!$code) {
                throw new RuntimeException('La solicitud ya fue atendida o expiró.');
            }
            $res = $this->resolve($code, $userId, false, $motivo);
            $this->pdo->commit();
            return $res;
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    /** Libera las solicitudes vencidas. Idempotente y barato (índice usado+fecha_expiracion). */
    public function expire(): int
    {
        $ids = $this->pdo->query('SELECT id FROM codigos_cancelacion WHERE usado = 0 AND fecha_expiracion <= NOW()')->fetchAll(PDO::FETCH_COLUMN);
        $n = 0;
        foreach ($ids as $id) {
            $own = !$this->pdo->inTransaction();
            try {
                if ($own) $this->pdo->beginTransaction();
                $st = $this->pdo->prepare('SELECT * FROM codigos_cancelacion WHERE id = ? AND usado = 0 FOR UPDATE');
                $st->execute([$id]);
                if ($code = $st->fetch(PDO::FETCH_ASSOC)) {
                    $this->release($code, self::ST_EXPIRADA, null);
                    $this->log((int)$code['orden_id'], 'CANCELACION_EXPIRADA', sprintf(
                        'Expiró sin autorizar la solicitud de %d × %s', (int)$code['cantidad_solicitada'], $this->productName((int)$code['producto_id'])
                    ), null);
                    $n++;
                }
                if ($own) $this->pdo->commit();
            } catch (Throwable $e) {
                if ($own) $this->rollback();
                error_log('Cancellations::expire ' . $e->getMessage());
            }
        }
        return $n;
    }

    /** El PIN solo lo ve el administrador (en Autorizaciones y por correo). */
    public static function canSeePin(): bool
    {
        return self::isAdmin();
    }

    /** Solo el administrador puede quitar productos sin PIN. */
    public static function isAdmin(): bool
    {
        return function_exists('getUserInfo') && (getUserInfo()['rol'] ?? '') === 'administrador';
    }

    /**
     * Administrador: quita un producto enviado en cualquier etapa (en preparación,
     * listo o por autorizar) sin PIN. No se borra el registro: todas sus unidades
     * quedan canceladas, se cierran sus solicitudes de PIN y queda en la bitácora.
     * @return array{producto:string, cantidad:int, preparadas:int, nuevo_total:float}
     */
    public function removeItem(int $userId, int $ordenId, int $opId, string $razon): array
    {
        if ($razon === '') {
            throw new RuntimeException('Indica el motivo para quitar el producto.');
        }
        $this->pdo->beginTransaction();
        try {
            $item = $this->lockItem($ordenId, $opId);
            $activas = $item['cantidad'] - $item['cancelado'];
            if ($activas <= 0) {
                throw new RuntimeException('Este producto ya está cancelado.');
            }

            $pagos = $this->pdo->prepare('SELECT COUNT(*) FROM pagos_parciales WHERE orden_id = ?');
            $pagos->execute([$ordenId]);
            if ((int)$pagos->fetchColumn() > 0) {
                throw new RuntimeException('La cuenta ya tiene pagos registrados. Anúlalos en "Dividir cuenta" antes de quitar productos.');
            }

            // Cerrar las solicitudes de PIN abiertas de este producto
            $codes = $this->pdo->prepare('SELECT id FROM codigos_cancelacion WHERE orden_producto_id = ? AND usado = 0 FOR UPDATE');
            $codes->execute([$opId]);
            $cerradas = 0;
            foreach ($codes->fetchAll(PDO::FETCH_COLUMN) as $codeId) {
                $this->closeCode((int)$codeId, self::ST_CERRADA, $userId);
                $cerradas++;
            }

            $this->pdo->prepare('UPDATE orden_productos SET cancelado = cantidad, pendiente_cancelacion = 0 WHERE id = ?')->execute([$opId]);

            $preparadas = min($item['preparado'], $activas);
            $this->log($ordenId, 'PRODUCTO_ELIMINADO', sprintf(
                'Quitó %d × %s sin PIN (administrador)%s%s. Motivo: %s',
                $activas, $item['nombre'],
                $preparadas > 0 ? ", {$preparadas} ya preparada(s)" : '',
                $cerradas > 0 ? ", cerró {$cerradas} solicitud(es) de PIN" : '',
                $razon
            ), $userId);

            $this->recalcTotal($ordenId);
            $tot = $this->pdo->prepare('SELECT total FROM ordenes WHERE id = ?');
            $tot->execute([$ordenId]);
            $nuevoTotal = (float)$tot->fetchColumn();

            $this->pdo->commit();
            return ['producto' => $item['nombre'], 'cantidad' => $activas, 'preparadas' => $preparadas, 'nuevo_total' => $nuevoTotal];
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    // ------------------------------------------------------------------
    // Orden completa
    // ------------------------------------------------------------------

    /** Cancela una orden abierta completa (solo autorizadores). */
    public function cancelOrder(int $userId, int $ordenId, string $razon): array
    {
        if ($razon === '') {
            throw new RuntimeException('Indica el motivo de la cancelación.');
        }
        $this->pdo->beginTransaction();
        try {
            $st = $this->pdo->prepare('SELECT o.id, o.codigo, o.estado, o.mesa_id, m.nombre AS mesa FROM ordenes o LEFT JOIN mesas m ON m.id = o.mesa_id WHERE o.id = ? FOR UPDATE');
            $st->execute([$ordenId]);
            $orden = $st->fetch(PDO::FETCH_ASSOC);
            if (!$orden) {
                throw new RuntimeException('La orden no existe.');
            }
            if ($orden['estado'] !== 'abierta') {
                throw new RuntimeException('Solo se pueden cancelar órdenes abiertas (esta está ' . $orden['estado'] . ').');
            }
            $pagos = $this->pdo->prepare('SELECT COUNT(*), COALESCE(SUM(monto),0) FROM pagos_parciales WHERE orden_id = ?');
            $pagos->execute([$ordenId]);
            [$nPagos, $montoPagos] = $pagos->fetch(PDO::FETCH_NUM);
            if ((int)$nPagos > 0) {
                throw new RuntimeException(sprintf('La orden ya tiene %d pago(s) parcial(es) por $%s. Anúlalos en "Dividir cuenta" antes de cancelar.', $nPagos, number_format((float)$montoPagos, 2)));
            }

            $sum = $this->pdo->prepare('
                SELECT COALESCE(SUM(op.cantidad - COALESCE(op.cancelado,0)),0) AS unidades,
                       COALESCE(SUM((op.cantidad - COALESCE(op.cancelado,0)) * p.precio),0) AS importe,
                       COALESCE(SUM(LEAST(COALESCE(op.preparado,0), op.cantidad - COALESCE(op.cancelado,0))),0) AS preparadas
                FROM orden_productos op JOIN productos p ON p.id = op.producto_id
                WHERE op.orden_id = ?');
            $sum->execute([$ordenId]);
            $s = $sum->fetch(PDO::FETCH_ASSOC);

            // Foto de cada producto antes de marcarlo cancelado
            $lin = $this->pdo->prepare('
                SELECT op.id, p.nombre, p.precio, op.cantidad,
                       COALESCE(op.cancelado,0) AS cancelado, COALESCE(op.pendiente_cancelacion,0) AS pendiente,
                       COALESCE(op.preparado,0) AS preparado, COALESCE(op.confirmado,1) AS confirmado
                FROM orden_productos op JOIN productos p ON p.id = op.producto_id
                WHERE op.orden_id = ? ORDER BY op.id');
            $lin->execute([$ordenId]);
            $lineas = [];
            $merma = 0.0;
            foreach ($lin->fetchAll(PDO::FETCH_ASSOC) as $l) {
                $activas = (int)$l['cantidad'] - (int)$l['cancelado'];
                $merma += min((int)$l['preparado'], max(0, $activas)) * (float)$l['precio'];
                $lineas[] = [
                    'id' => (int)$l['id'], 'nombre' => $l['nombre'], 'precio' => (float)$l['precio'],
                    'cantidad' => (int)$l['cantidad'], 'cancelado_antes' => (int)$l['cancelado'],
                    'pendiente' => (int)$l['pendiente'], 'preparado' => (int)$l['preparado'],
                    'enviado' => (int)$l['confirmado'] === 1,
                ];
            }

            // Cerrar solicitudes de PIN abiertas de esta orden
            $codes = $this->pdo->prepare('SELECT * FROM codigos_cancelacion WHERE orden_id = ? AND usado = 0 FOR UPDATE');
            $codes->execute([$ordenId]);
            $pinCerrados = 0;
            foreach ($codes->fetchAll(PDO::FETCH_ASSOC) as $code) {
                $this->closeCode((int)$code['id'], self::ST_CERRADA, $userId);
                $pinCerrados++;
            }

            $this->pdo->prepare('UPDATE orden_productos SET cancelado = cantidad, pendiente_cancelacion = 0 WHERE orden_id = ?')->execute([$ordenId]);
            // total = 0 (no se cobró); subtotal guarda el importe que se dejó de cobrar
            $this->pdo->prepare("UPDATE ordenes SET estado = 'cancelada', total = 0, subtotal = ?, cerrada_en = NOW(), cerrada_por_usuario_id = ? WHERE id = ?")
                ->execute([round((float)$s['importe'], 2), $userId, $ordenId]);

            if ($orden['mesa_id']) {
                $otras = $this->pdo->prepare("SELECT COUNT(*) FROM ordenes WHERE mesa_id = ? AND estado = 'abierta' AND id <> ?");
                $otras->execute([$orden['mesa_id'], $ordenId]);
                if ((int)$otras->fetchColumn() === 0) {
                    $this->pdo->prepare("UPDATE mesas SET estado = 'disponible' WHERE id = ?")->execute([$orden['mesa_id']]);
                }
            }

            $this->log($ordenId, 'ORDEN_CANCELADA', sprintf(
                'Orden cancelada: %d unidad(es) por $%s%s%s. Motivo: %s',
                (int)$s['unidades'], number_format((float)$s['importe'], 2),
                (int)$s['preparadas'] > 0 ? " ({$s['preparadas']} ya preparada(s))" : '',
                $pinCerrados > 0 ? ", cerró {$pinCerrados} solicitud(es) de PIN" : '',
                $razon
            ), $userId);
            $this->log($ordenId, self::SNAPSHOT, json_encode([
                'v' => 1,
                'motivo' => $razon,
                'unidades' => (int)$s['unidades'],
                'importe' => round((float)$s['importe'], 2),
                'preparadas' => (int)$s['preparadas'],
                'merma' => round($merma, 2),
                'pin_cerrados' => $pinCerrados,
                'lineas' => $lineas,
            ], JSON_UNESCAPED_UNICODE), $userId);

            $this->pdo->commit();
            return ['orden' => $orden['codigo'], 'mesa' => $orden['mesa'], 'unidades' => (int)$s['unidades'], 'importe' => (float)$s['importe']];
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    /**
     * Registro de auditoría de una orden cancelada.
     * Devuelve null si la orden no está cancelada. 'origen' indica qué tan completo es:
     *   'completo' → hay foto JSON por producto
     *   'basico'   → solo el texto de la bitácora (cancelada antes de existir la foto)
     *   'sin_registro' → cancelada con la versión anterior (borraba productos y no registraba nada)
     */
    public function cancellationRecord(int $ordenId): ?array
    {
        $st = $this->pdo->prepare("
            SELECT o.estado, o.cerrada_en, o.subtotal,
                   COALESCE(NULLIF(u.nombre_completo, ''), u.username) AS usuario
            FROM ordenes o LEFT JOIN usuarios u ON u.id = o.cerrada_por_usuario_id
            WHERE o.id = ?");
        $st->execute([$ordenId]);
        $o = $st->fetch(PDO::FETCH_ASSOC);
        if (!$o || $o['estado'] !== 'cancelada') {
            return null;
        }

        $logs = $this->pdo->prepare("
            SELECT h.accion, h.detalle, h.fecha_accion, COALESCE(NULLIF(u.nombre_completo, ''), u.username) AS usuario
            FROM historial_ordenes h LEFT JOIN usuarios u ON u.id = h.usuario_id
            WHERE h.orden_id = ? AND h.accion IN ('ORDEN_CANCELADA', ?)
            ORDER BY h.id DESC");
        $logs->execute([$ordenId, self::SNAPSHOT]);
        $texto = null;
        $foto = null;
        foreach ($logs->fetchAll(PDO::FETCH_ASSOC) as $l) {
            if ($l['accion'] === self::SNAPSHOT && $foto === null) {
                $foto = json_decode((string)$l['detalle'], true) ?: null;
            } elseif ($l['accion'] === 'ORDEN_CANCELADA' && $texto === null) {
                $texto = $l;
            }
        }

        $origen = $foto ? 'completo' : ($texto ? 'basico' : 'sin_registro');
        return [
            'origen' => $origen,
            'usuario' => $o['usuario'] ?: ($texto['usuario'] ?? null),
            'fecha' => $o['cerrada_en'] ?: ($texto['fecha_accion'] ?? null),
            'motivo' => $foto['motivo'] ?? ($texto ? self::motivoDe((string)$texto['detalle']) : null),
            'importe' => $foto['importe'] ?? ((float)$o['subtotal'] > 0 ? (float)$o['subtotal'] : null),
            'unidades' => $foto['unidades'] ?? null,
            'preparadas' => $foto['preparadas'] ?? null,
            'merma' => $foto['merma'] ?? null,
            'pin_cerrados' => $foto['pin_cerrados'] ?? null,
            'lineas' => $foto ? array_column($foto['lineas'] ?? [], null, 'id') : [],
            'detalle' => $texto['detalle'] ?? null,
        ];
    }

    /** Extrae el motivo de un texto de bitácora ("… Motivo: X"). */
    public static function motivoDe(string $detalle): ?string
    {
        return preg_match('/Motivo:\s*(.+)$/su', $detalle, $m) ? trim($m[1]) : null;
    }

    /** Resumen de lo que se perdería al cancelar la orden (para el diálogo). */
    public function orderSummary(int $ordenId): array
    {
        $st = $this->pdo->prepare('
            SELECT o.estado, o.codigo, m.nombre AS mesa,
                   COALESCE(SUM(op.cantidad - COALESCE(op.cancelado,0)),0) AS unidades,
                   COALESCE(SUM((op.cantidad - COALESCE(op.cancelado,0)) * p.precio),0) AS importe,
                   COALESCE(SUM(LEAST(COALESCE(op.preparado,0), op.cantidad - COALESCE(op.cancelado,0))),0) AS preparadas,
                   (SELECT COUNT(*) FROM pagos_parciales pp WHERE pp.orden_id = o.id) AS pagos,
                   (SELECT COUNT(*) FROM codigos_cancelacion c WHERE c.orden_id = o.id AND c.usado = 0) AS solicitudes
            FROM ordenes o
            LEFT JOIN mesas m ON m.id = o.mesa_id
            LEFT JOIN orden_productos op ON op.orden_id = o.id
            LEFT JOIN productos p ON p.id = op.producto_id
            WHERE o.id = ?
            GROUP BY o.id');
        $st->execute([$ordenId]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    // ------------------------------------------------------------------
    // Consultas para Autorizaciones
    // ------------------------------------------------------------------

    /** Solicitudes vigentes, la más próxima a expirar primero. */
    public function pending(): array
    {
        return $this->pdo->query("
            SELECT c.id, c.codigo, c.orden_id, c.cantidad_solicitada, c.razon, c.fecha_creacion,
                   p.nombre AS producto, p.precio, m.nombre AS mesa, o.codigo AS orden_codigo,
                   COALESCE(u.nombre_completo, u.username, '—') AS solicitante,
                   COALESCE(op.cantidad, 0) AS cantidad_total, COALESCE(op.preparado, 0) AS preparado,
                   GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), c.fecha_expiracion)) AS restantes,
                   GREATEST(60, TIMESTAMPDIFF(SECOND, c.fecha_creacion, c.fecha_expiracion)) AS ttl,
                   TIMESTAMPDIFF(SECOND, c.fecha_creacion, NOW()) AS transcurridos
            FROM codigos_cancelacion c
            JOIN productos p ON p.id = c.producto_id
            JOIN ordenes o ON o.id = c.orden_id
            LEFT JOIN mesas m ON m.id = o.mesa_id
            LEFT JOIN usuarios u ON u.id = c.solicitado_por
            LEFT JOIN orden_productos op ON op.id = c.orden_producto_id
            WHERE c.usado = 0 AND c.fecha_expiracion > NOW()
            ORDER BY c.fecha_expiracion ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Últimos movimientos de cancelación (auditoría). */
    public function recent(int $limit = 12): array
    {
        $st = $this->pdo->prepare("
            SELECT h.accion, h.detalle, h.fecha_accion, h.orden_id, o.codigo AS orden_codigo, m.nombre AS mesa,
                   COALESCE(u.nombre_completo, u.username) AS usuario
            FROM historial_ordenes h
            LEFT JOIN ordenes o ON o.id = h.orden_id
            LEFT JOIN mesas m ON m.id = o.mesa_id
            LEFT JOIN usuarios u ON u.id = h.usuario_id
            WHERE h.accion IN ('SOLICITUD_CANCELACION','CANCELACION_AUTORIZADA','CANCELACION_RECHAZADA',
                               'CANCELACION_EXPIRADA','CANCELACION_DIRECTA','ORDEN_CANCELADA','PRODUCTO_ELIMINADO')
            ORDER BY h.id DESC
            LIMIT " . max(1, min(50, $limit)));
        $st->execute();
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Estados que muestra el historial (clave => etiqueta). */
    public const ESTADOS = [
        'pendiente'  => 'Pendiente',
        'autorizada' => 'Autorizada',
        'rechazada'  => 'Rechazada',
        'expirada'   => 'Expiró',
        'cerrada'    => 'Cerrada por admin',
        'quitado'    => 'Quitado por admin',
        'orden'      => 'Orden cancelada',
        'directa'    => 'Cancelación directa',
    ];

    /**
     * Historial completo de cancelaciones para auditoría: cada solicitud de PIN (quién la pidió,
     * motivo, quién la resolvió, cómo y en cuánto tiempo) más las acciones directas del
     * administrador (producto quitado sin PIN, orden cancelada). Nunca incluye los PIN.
     *
     * @param array{desde:string, hasta:string, estado?:string, solicito?:int, resolvio?:int, q?:string} $f
     *        desde/hasta en Y-m-d (inclusive)
     * @return list<array<string,mixed>> más reciente primero (máx. 1000)
     */
    public function history(array $f): array
    {
        $desde = $f['desde'] . ' 00:00:00';
        $hasta = $f['hasta'] . ' 23:59:59';

        // 1) Solicitudes con PIN
        $st = $this->pdo->prepare("
            SELECT c.id, c.orden_id, c.cantidad_solicitada AS cantidad, c.razon, c.usado,
                   c.fecha_creacion, c.fecha_expiracion, c.fecha_autorizacion,
                   c.solicitado_por, c.autorizado_por,
                   p.nombre AS producto, p.precio, o.codigo AS orden_codigo, m.nombre AS mesa,
                   COALESCE(us.nombre_completo, us.username) AS solicito_nombre,
                   COALESCE(ua.nombre_completo, ua.username) AS resolvio_nombre,
                   (SELECT h.id FROM historial_ordenes h
                     WHERE h.orden_id = c.orden_id AND (
                           (c.usado = 2 AND h.accion = 'CANCELACION_RECHAZADA'
                             AND h.fecha_accion BETWEEN c.fecha_autorizacion - INTERVAL 5 SECOND AND c.fecha_autorizacion + INTERVAL 5 SECOND)
                        OR (c.usado = 1 AND c.autorizado_por IS NULL AND h.fecha_accion >= c.fecha_creacion
                             AND (h.accion = 'ORDEN_CANCELADA'
                                  OR (h.accion IN ('CANCELACION_RECHAZADA','CANCELACION_EXPIRADA','PRODUCTO_ELIMINADO')
                                      AND h.detalle LIKE CONCAT('%', p.nombre, '%')))))
                     ORDER BY h.id LIMIT 1) AS hid
            FROM codigos_cancelacion c
            JOIN productos p ON p.id = c.producto_id
            LEFT JOIN ordenes o ON o.id = c.orden_id
            LEFT JOIN mesas m ON m.id = o.mesa_id
            LEFT JOIN usuarios us ON us.id = c.solicitado_por
            LEFT JOIN usuarios ua ON ua.id = c.autorizado_por
            WHERE c.fecha_creacion BETWEEN ? AND ?
            ORDER BY c.id DESC
            LIMIT 1000
        ");
        $st->execute([$desde, $hasta]);
        $codes = $st->fetchAll(PDO::FETCH_ASSOC);

        // Eventos de bitácora que explican rechazos y solicitudes antiguas
        $hids = array_values(array_filter(array_map(static fn($r) => (int)$r['hid'], $codes)));
        $eventos = [];
        if ($hids) {
            $q = $this->pdo->prepare('SELECT h.id, h.accion, h.detalle, h.fecha_accion, h.usuario_id, COALESCE(u.nombre_completo, u.username) AS usuario
                FROM historial_ordenes h LEFT JOIN usuarios u ON u.id = h.usuario_id
                WHERE h.id IN (' . implode(',', array_fill(0, count($hids), '?')) . ')');
            $q->execute($hids);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $ev) {
                $eventos[(int)$ev['id']] = $ev;
            }
        }

        $rows = [];
        $ahora = time();
        foreach ($codes as $c) {
            $ev = $eventos[(int)$c['hid']] ?? null;
            $usado = (int)$c['usado'];
            $resolvioId = $c['autorizado_por'] !== null ? (int)$c['autorizado_por'] : null;
            $resolvio = $c['resolvio_nombre'];
            $fechaRes = $c['fecha_autorizacion'];
            $nota = null;

            if ($usado === self::ST_PENDIENTE) {
                $estado = strtotime($c['fecha_expiracion']) > $ahora ? 'pendiente' : 'expirada';
                $fechaRes = $estado === 'expirada' ? $c['fecha_expiracion'] : null;
            } elseif ($usado === self::ST_AUTORIZADA && $resolvioId !== null) {
                $estado = 'autorizada';
            } elseif ($usado === self::ST_RECHAZADA) {
                $estado = 'rechazada';
                $nota = $ev ? self::motivoDe($ev['detalle']) : null;
            } elseif ($usado === self::ST_EXPIRADA) {
                $estado = 'expirada';
                $fechaRes = $c['fecha_expiracion'];
            } elseif ($usado === self::ST_CERRADA) {
                $estado = 'cerrada';
            } else {
                // Solicitud anterior a este cambio: se deduce de la bitácora
                $mapa = ['CANCELACION_RECHAZADA' => 'rechazada', 'CANCELACION_EXPIRADA' => 'expirada', 'PRODUCTO_ELIMINADO' => 'cerrada', 'ORDEN_CANCELADA' => 'cerrada'];
                $estado = $ev ? ($mapa[$ev['accion']] ?? 'cerrada') : 'cerrada';
                if ($ev) {
                    $resolvio = $ev['usuario'];
                    $resolvioId = $ev['usuario_id'] !== null ? (int)$ev['usuario_id'] : null;
                    $fechaRes = $estado === 'expirada' ? $c['fecha_expiracion'] : $ev['fecha_accion'];
                    $nota = $estado === 'rechazada' ? self::motivoDe($ev['detalle']) : null;
                } else {
                    $nota = 'Sin detalle en la bitácora';
                }
            }

            $responde = in_array($estado, ['autorizada', 'rechazada', 'cerrada'], true) && $fechaRes
                ? max(0, strtotime($fechaRes) - strtotime($c['fecha_creacion'])) : null;

            $rows[] = [
                'tipo' => 'pin', 'estado' => $estado, 'fecha' => $c['fecha_creacion'],
                'orden_id' => (int)$c['orden_id'], 'orden_codigo' => $c['orden_codigo'], 'mesa' => $c['mesa'],
                'producto' => $c['producto'], 'cantidad' => (int)$c['cantidad'],
                'importe' => round((int)$c['cantidad'] * (float)$c['precio'], 2),
                'motivo' => $c['razon'],
                'solicito_id' => (int)$c['solicitado_por'], 'solicito' => $c['solicito_nombre'],
                'resolvio_id' => $estado === 'expirada' ? null : $resolvioId,
                'resolvio' => $estado === 'expirada' ? null : $resolvio,
                'resuelto_en' => $fechaRes, 'responde_seg' => $responde,
                'expira' => $c['fecha_expiracion'], 'nota' => $nota,
            ];
        }

        // 2) Acciones directas del administrador (sin PIN)
        $st = $this->pdo->prepare("
            SELECT h.id, h.orden_id, h.accion, h.detalle, h.fecha_accion, h.usuario_id,
                   COALESCE(u.nombre_completo, u.username) AS usuario,
                   o.codigo AS orden_codigo, o.subtotal, m.nombre AS mesa
            FROM historial_ordenes h
            LEFT JOIN usuarios u ON u.id = h.usuario_id
            LEFT JOIN ordenes o ON o.id = h.orden_id
            LEFT JOIN mesas m ON m.id = o.mesa_id
            WHERE h.accion IN ('PRODUCTO_ELIMINADO','ORDEN_CANCELADA','CANCELACION_DIRECTA')
              AND h.fecha_accion BETWEEN ? AND ?
            ORDER BY h.id DESC
            LIMIT 500
        ");
        $st->execute([$desde, $hasta]);
        $precio = $this->pdo->prepare('SELECT p.precio FROM orden_productos op JOIN productos p ON p.id = op.producto_id WHERE op.orden_id = ? AND p.nombre = ? LIMIT 1');
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $h) {
            $producto = null;
            $cantidad = null;
            $importe = null;
            if ($h['accion'] === 'PRODUCTO_ELIMINADO' && preg_match('/^Quitó (\d+) × (.+?) sin PIN/u', $h['detalle'], $m)) {
                $cantidad = (int)$m[1];
                $producto = $m[2];
                $precio->execute([$h['orden_id'], $producto]);
                $p = $precio->fetchColumn();
                $importe = $p !== false ? round($cantidad * (float)$p, 2) : null;
            } elseif ($h['accion'] === 'ORDEN_CANCELADA') {
                $producto = 'Orden completa';
                if (preg_match('/(\d+) unidad\(es\) por \$([\d,.]+)/u', $h['detalle'], $m)) {
                    $cantidad = (int)$m[1];
                    $importe = (float)str_replace(',', '', $m[2]);
                } elseif ((float)$h['subtotal'] > 0) {
                    $importe = (float)$h['subtotal'];
                }
            } elseif (preg_match('/(\d+)\s*×\s*([^.]+)/u', $h['detalle'], $m)) {
                $cantidad = (int)$m[1];
                $producto = trim($m[2]);
            }
            $estado = ['PRODUCTO_ELIMINADO' => 'quitado', 'ORDEN_CANCELADA' => 'orden', 'CANCELACION_DIRECTA' => 'directa'][$h['accion']];
            $rows[] = [
                'tipo' => 'directa', 'estado' => $estado, 'fecha' => $h['fecha_accion'],
                'orden_id' => (int)$h['orden_id'], 'orden_codigo' => $h['orden_codigo'], 'mesa' => $h['mesa'],
                'producto' => $producto ?? '—', 'cantidad' => $cantidad, 'importe' => $importe,
                'motivo' => self::motivoDe($h['detalle']),
                'solicito_id' => null, 'solicito' => null,
                'resolvio_id' => $h['usuario_id'] !== null ? (int)$h['usuario_id'] : null, 'resolvio' => $h['usuario'],
                'resuelto_en' => $h['fecha_accion'], 'responde_seg' => null, 'expira' => null,
                'nota' => $producto === null ? $h['detalle'] : null,
            ];
        }

        // Filtros
        $estado = $f['estado'] ?? '';
        $solicito = (int)($f['solicito'] ?? 0);
        $resolvio = (int)($f['resolvio'] ?? 0);
        $q = mb_strtolower(trim((string)($f['q'] ?? '')));
        $rows = array_values(array_filter($rows, static function ($r) use ($estado, $solicito, $resolvio, $q) {
            if ($estado !== '' && $r['estado'] !== $estado) return false;
            if ($solicito && $r['solicito_id'] !== $solicito) return false;
            if ($resolvio && $r['resolvio_id'] !== $resolvio) return false;
            if ($q !== '') {
                $txt = mb_strtolower(implode(' ', [$r['producto'], $r['mesa'], $r['orden_codigo'], $r['motivo'], $r['solicito'], $r['resolvio'], $r['nota']]));
                if (!str_contains($txt, $q)) return false;
            }
            return true;
        }));
        usort($rows, static fn($a, $b) => strcmp($b['fecha'], $a['fecha']));
        return $rows;
    }

    /** Totales del historial: por estado, por quien solicita y por quien resuelve. */
    public static function historySummary(array $rows): array
    {
        $s = ['solicitudes' => 0, 'autorizadas' => 0, 'rechazadas' => 0, 'expiradas' => 0, 'pendientes' => 0,
              'directas' => 0, 'importe_cancelado' => 0.0, 'responde' => [], 'por_mesero' => [], 'por_autorizador' => []];
        foreach ($rows as $r) {
            $cancelado = in_array($r['estado'], ['autorizada', 'quitado', 'orden', 'directa'], true);
            if ($cancelado) $s['importe_cancelado'] += (float)$r['importe'];
            if ($r['tipo'] === 'pin') {
                $s['solicitudes']++;
                $k = ['autorizada' => 'autorizadas', 'rechazada' => 'rechazadas', 'expirada' => 'expiradas', 'pendiente' => 'pendientes'][$r['estado']] ?? null;
                if ($k) $s[$k]++;
                if ($r['responde_seg'] !== null && in_array($r['estado'], ['autorizada', 'rechazada'], true)) $s['responde'][] = $r['responde_seg'];

                $m = $r['solicito'] ?? '—';
                $s['por_mesero'][$m] ??= ['solicitudes' => 0, 'autorizadas' => 0, 'rechazadas' => 0, 'expiradas' => 0, 'importe' => 0.0];
                $s['por_mesero'][$m]['solicitudes']++;
                if ($k && $k !== 'pendientes') $s['por_mesero'][$m][$k]++;
                if ($r['estado'] === 'autorizada') $s['por_mesero'][$m]['importe'] += (float)$r['importe'];
            } else {
                $s['directas']++;
            }
            if ($r['resolvio'] && in_array($r['estado'], ['autorizada', 'rechazada', 'cerrada', 'quitado', 'orden', 'directa'], true)) {
                $a = $r['resolvio'];
                $s['por_autorizador'][$a] ??= ['autorizo' => 0, 'rechazo' => 0, 'directas' => 0, 'importe' => 0.0, 'responde' => []];
                if ($r['estado'] === 'autorizada') $s['por_autorizador'][$a]['autorizo']++;
                elseif ($r['estado'] === 'rechazada') $s['por_autorizador'][$a]['rechazo']++;
                elseif ($r['estado'] !== 'cerrada') $s['por_autorizador'][$a]['directas']++;
                if ($cancelado) $s['por_autorizador'][$a]['importe'] += (float)$r['importe'];
                if ($r['responde_seg'] !== null && in_array($r['estado'], ['autorizada', 'rechazada'], true)) $s['por_autorizador'][$a]['responde'][] = $r['responde_seg'];
            }
        }
        $prom = static fn(array $v) => $v ? (int)round(array_sum($v) / count($v)) : null;
        $s['responde_prom'] = $prom($s['responde']);
        foreach ($s['por_autorizador'] as &$a) {
            $a['responde_prom'] = $prom($a['responde']);
            unset($a['responde']);
        }
        unset($a, $s['responde']);
        uasort($s['por_mesero'], static fn($x, $y) => $y['solicitudes'] <=> $x['solicitudes']);
        uasort($s['por_autorizador'], static fn($x, $y) => ($y['autorizo'] + $y['rechazo'] + $y['directas']) <=> ($x['autorizo'] + $x['rechazo'] + $x['directas']));
        return $s;
    }

    // ------------------------------------------------------------------
    // Internos
    // ------------------------------------------------------------------

    private function resolve(array $code, int $userId, bool $approve, string $motivo): array
    {
        $ordenId = (int)$code['orden_id'];
        $item = $this->lockItem($ordenId, (int)$code['orden_producto_id'], false);
        $estado = $item['estado'] ?? null;

        if ($approve && $estado !== 'abierta') {
            $this->release($code, self::ST_CERRADA, $userId);
            return ['descartada' => true];
        }

        if ($approve) {
            $qty = min((int)$code['cantidad_solicitada'], $item['pendiente']);
            $this->pdo->prepare('UPDATE orden_productos SET cancelado = cancelado + ?, pendiente_cancelacion = GREATEST(pendiente_cancelacion - ?, 0) WHERE id = ?')
                ->execute([$qty, $qty, $item['id']]);
            $this->pdo->prepare('UPDATE codigos_cancelacion SET usado = ?, autorizado_por = ?, fecha_autorizacion = NOW() WHERE id = ?')
                ->execute([self::ST_AUTORIZADA, $userId, $code['id']]);
            $this->log($ordenId, 'CANCELACION_AUTORIZADA', sprintf('Autorizó cancelar %d × %s. Motivo: %s', $qty, $item['nombre'], $code['razon'] ?: '—'), $userId);
            $this->recalcTotal($ordenId);
        } else {
            $qty = (int)$code['cantidad_solicitada'];
            $this->release($code, self::ST_RECHAZADA, $userId);
            $this->log($ordenId, 'CANCELACION_RECHAZADA', sprintf('Rechazó cancelar %d × %s%s', $qty, $item['nombre'], $motivo !== '' ? ". Motivo: {$motivo}" : ''), $userId);
        }

        $sol = $this->pdo->prepare('SELECT COALESCE(nombre_completo, username) FROM usuarios WHERE id = ?');
        $sol->execute([$code['solicitado_por']]);
        $tot = $this->pdo->prepare('SELECT total, codigo FROM ordenes WHERE id = ?');
        $tot->execute([$ordenId]);
        $o = $tot->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'codigo' => ''];

        return [
            'mesa' => $item['mesa'], 'producto' => $item['nombre'], 'cantidad' => $qty,
            'solicitante' => $sol->fetchColumn() ?: '—', 'razon' => $code['razon'],
            'orden' => $o['codigo'], 'nuevo_total' => (float)$o['total'],
        ];
    }

    /** Devuelve las unidades pendientes y cierra el código sin autorizar (rechazada, expirada o cerrada). */
    private function release(array $code, int $estado, ?int $userId): void
    {
        if (!empty($code['orden_producto_id'])) {
            $this->pdo->prepare('UPDATE orden_productos SET pendiente_cancelacion = GREATEST(COALESCE(pendiente_cancelacion,0) - ?, 0) WHERE id = ?')
                ->execute([(int)$code['cantidad_solicitada'], $code['orden_producto_id']]);
        }
        $this->closeCode((int)$code['id'], $estado, $userId);
    }

    /** Marca una solicitud como resuelta: estado, quién (null = sistema) y cuándo. */
    private function closeCode(int $codeId, int $estado, ?int $userId): void
    {
        $this->pdo->prepare('UPDATE codigos_cancelacion SET usado = ?, autorizado_por = ?, fecha_autorizacion = NOW() WHERE id = ?')
            ->execute([$estado, $userId, $codeId]);
    }

    private function lockItem(int $ordenId, int $opId, bool $mustBeOpen = true): array
    {
        $st = $this->pdo->prepare("
            SELECT op.id, op.producto_id, op.cantidad, COALESCE(op.preparado,0) AS preparado,
                   COALESCE(op.cancelado,0) AS cancelado, COALESCE(op.pendiente_cancelacion,0) AS pendiente,
                   p.nombre, o.estado, COALESCE(m.nombre, '') AS mesa
            FROM orden_productos op
            JOIN productos p ON p.id = op.producto_id
            JOIN ordenes o ON o.id = op.orden_id
            LEFT JOIN mesas m ON m.id = o.mesa_id
            WHERE op.id = ? AND op.orden_id = ?
            FOR UPDATE");
        $st->execute([$opId, $ordenId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException('El producto ya no está en la orden.');
        }
        if ($mustBeOpen && $row['estado'] !== 'abierta') {
            throw new RuntimeException('La orden ya no está abierta.');
        }
        foreach (['cantidad', 'preparado', 'cancelado', 'pendiente'] as $k) {
            $row[$k] = (int)$row[$k];
        }
        return $row;
    }

    /** Mismo criterio que cerrar_orden.php; no toca órdenes divididas con pagos. */
    private function recalcTotal(int $ordenId): void
    {
        $chk = $this->pdo->prepare('SELECT division_cuenta, (SELECT COUNT(*) FROM pagos_parciales WHERE orden_id = ?) FROM ordenes WHERE id = ?');
        $chk->execute([$ordenId, $ordenId]);
        [$division, $pagos] = $chk->fetch(PDO::FETCH_NUM) ?: [0, 0];
        if ((int)$division === 1 && (int)$pagos > 0) {
            return;
        }
        $this->pdo->prepare('
            UPDATE ordenes SET total = (
                SELECT COALESCE(SUM((op.cantidad - COALESCE(op.cancelado,0)) * p.precio), 0)
                FROM orden_productos op JOIN productos p ON p.id = op.producto_id
                WHERE op.orden_id = ?
            ) WHERE id = ?')->execute([$ordenId, $ordenId]);
    }

    private function newPin(): string
    {
        $st = $this->pdo->prepare('SELECT 1 FROM codigos_cancelacion WHERE codigo = ? AND usado = 0');
        for ($i = 0; $i < 20; $i++) {
            $pin = (string)random_int(100000, 999999);
            $st->execute([$pin]);
            if (!$st->fetchColumn()) {
                return $pin;
            }
        }
        throw new RuntimeException('No se pudo generar un PIN único; intenta de nuevo.');
    }

    private function productName(int $productoId): string
    {
        $st = $this->pdo->prepare('SELECT nombre FROM productos WHERE id = ?');
        $st->execute([$productoId]);
        return (string)($st->fetchColumn() ?: 'producto');
    }

    private function log(int $ordenId, string $accion, string $detalle, ?int $userId): void
    {
        $this->pdo->prepare('INSERT INTO historial_ordenes (orden_id, accion, detalle, usuario_id) VALUES (?, ?, ?, ?)')
            ->execute([$ordenId, $accion, $detalle, $userId]);
    }

    private function rollback(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }
}
