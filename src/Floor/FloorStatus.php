<?php
/**
 * FloorStatus — Estado del salón para la vista de Mesas.
 *
 * Por mesa: orden abierta (código, mesero, personas, minutos, total, descuento manual,
 * cuenta dividida y lo ya pagado), avance de preparación por área y alertas
 * (cancelaciones pendientes, productos capturados sin enviar a preparación).
 *
 * Las promociones que realmente se aplican a cada orden las calcula
 * controllers/newPos/orden_actual.php (motor de promociones); aquí solo se listan
 * las promociones vigentes con el mismo criterio que usa ese motor.
 */

namespace POS\Floor;

use PDO;

final class FloorStatus
{
    private const AREA_BY_CATEGORY = ['comidas' => 'cocina', 'bebidas' => 'bar', 'desayunos' => 'desayunos'];

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function tables(): array
    {
        $rows = $this->pdo->query("
            SELECT m.id, m.nombre, COALESCE(m.aplicar_promociones, 1) AS aplicar_promociones,
                   COALESCE(m.es_para_llevar, 0) AS es_para_llevar,
                   o.id AS orden_id, o.codigo, o.total, o.subtotal, o.creada_en, o.numero_personas,
                   COALESCE(o.es_personal, 0) AS es_personal,
                   COALESCE(o.aplicar_descuento_porcentaje, 0) AS aplicar_descuento,
                   COALESCE(o.descuento_porcentaje_valor, 0) AS descuento_pct,
                   COALESCE(o.division_cuenta, 0) AS division_cuenta,
                   COALESCE(o.numero_divisiones, 0) AS numero_divisiones,
                   TIMESTAMPDIFF(MINUTE, o.creada_en, NOW()) AS minutos,
                   COALESCE(u.nombre_completo, u.username) AS mesero,
                   (SELECT COALESCE(SUM(pp.monto), 0) FROM pagos_parciales pp WHERE pp.orden_id = o.id) AS pagado,
                   (SELECT COUNT(*) FROM pagos_parciales pp WHERE pp.orden_id = o.id) AS pagos
            FROM mesas m
            LEFT JOIN ordenes o ON o.id = (
                SELECT MAX(o2.id) FROM ordenes o2 WHERE o2.mesa_id = m.id AND o2.estado = 'abierta'
            )
            LEFT JOIN usuarios u ON o.usuario_id = u.id
            ORDER BY m.nombre
        ")->fetchAll(PDO::FETCH_ASSOC);

        $progress = $this->progress(array_filter(array_column($rows, 'orden_id')));

        $out = [];
        foreach ($rows as $r) {
            $table = [
                'id'          => (int)$r['id'],
                'nombre'      => $r['nombre'],
                'para_llevar' => (bool)$r['es_para_llevar'],
                'promos'      => (bool)$r['aplicar_promociones'] && !$r['es_para_llevar'],
                'ocupada'     => $r['orden_id'] !== null,
                'orden'       => null,
            ];
            if ($r['orden_id'] !== null) {
                $oid = (int)$r['orden_id'];
                $table['orden'] = [
                    'id'          => $oid,
                    'codigo'      => $r['codigo'],
                    'mesero'      => $r['mesero'] ?: 'Sin asignar',
                    'personas'    => (int)$r['numero_personas'],
                    'creada_en'   => $r['creada_en'],
                    'minutos'     => (int)$r['minutos'],
                    'total'       => (float)$r['total'],
                    'personal'    => (bool)$r['es_personal'],
                    'descuento_pct' => $r['aplicar_descuento'] ? (float)$r['descuento_pct'] : 0.0,
                    'dividida'    => (bool)$r['division_cuenta'],
                    'divisiones'  => (int)$r['numero_divisiones'],
                    'pagado'      => (float)$r['pagado'],
                    'pagos'       => (int)$r['pagos'],
                    'avance'      => $progress[$oid] ?? self::emptyProgress(),
                ];
            }
            $out[] = $table;
        }
        return $out;
    }

    private static function emptyProgress(): array
    {
        return [
            'piezas' => 0, 'listas' => 0, 'pendientes' => 0, 'cancelacion' => 0, 'sin_enviar' => 0,
            'areas' => ['cocina' => 0, 'bar' => 0, 'desayunos' => 0],
        ];
    }

    /** Avance de preparación por orden y área */
    private function progress(array $orderIds): array
    {
        if (!$orderIds) {
            return [];
        }
        $orderIds = array_values(array_map('intval', $orderIds));
        $in = implode(',', array_fill(0, count($orderIds), '?'));
        $stmt = $this->pdo->prepare("
            SELECT op.orden_id, p.categoria,
                   SUM(GREATEST(COALESCE(op.cantidad,0) - COALESCE(op.cancelado,0), 0)) AS piezas,
                   SUM(COALESCE(op.preparado,0)) AS listas,
                   SUM(CASE WHEN COALESCE(op.confirmado,1) = 1
                            THEN GREATEST(COALESCE(op.cantidad,0) - COALESCE(op.preparado,0) - COALESCE(op.cancelado,0) - COALESCE(op.pendiente_cancelacion,0), 0)
                            ELSE 0 END) AS pendientes,
                   SUM(COALESCE(op.pendiente_cancelacion,0)) AS cancelacion,
                   SUM(CASE WHEN COALESCE(op.confirmado,1) = 0 THEN COALESCE(op.cantidad,0) ELSE 0 END) AS sin_enviar
            FROM orden_productos op
            JOIN productos p ON op.producto_id = p.id
            WHERE op.orden_id IN ($in) AND op.estado != 'eliminado'
            GROUP BY op.orden_id, p.categoria
        ");
        $stmt->execute($orderIds);

        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $oid = (int)$r['orden_id'];
            $out[$oid] = $out[$oid] ?? self::emptyProgress();
            foreach (['piezas', 'listas', 'pendientes', 'cancelacion', 'sin_enviar'] as $k) {
                $out[$oid][$k] += (int)$r[$k];
            }
            $area = self::AREA_BY_CATEGORY[$r['categoria']] ?? null;
            if ($area) {
                $out[$oid]['areas'][$area] += (int)$r['pendientes'];
            }
        }
        return $out;
    }

    /** Promociones vigentes (mismo criterio que el motor de orden_actual.php) */
    public function activePromotions(): array
    {
        $rows = $this->pdo->query("
            SELECT id, nombre, tipo, valor, aplica_a, fecha_fin, dias_activos, hora_inicio, hora_fin, minimo_productos
            FROM promociones
            WHERE activa = 1
              AND (fecha_inicio IS NULL OR fecha_inicio <= NOW())
              AND (fecha_fin IS NULL OR fecha_fin >= NOW())
            ORDER BY prioridad DESC, id DESC
        ")->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static function (array $p): array {
            $label = match ($p['tipo']) {
                '2x1'                 => '2×1',
                '3x2'                 => '3×2',
                'descuento_porcentaje' => rtrim(rtrim((string)$p['valor'], '0'), '.') . '% de descuento',
                'descuento_personal'  => rtrim(rtrim((string)$p['valor'], '0'), '.') . '% personal',
                'descuento_fijo'      => '$' . number_format((float)$p['valor'], 0) . ' de descuento',
                default               => ucfirst(str_replace('_', ' ', (string)$p['tipo'])),
            };
            return [
                'id'        => (int)$p['id'],
                'nombre'    => $p['nombre'],
                'tipo'      => $p['tipo'],
                'beneficio' => $label,
                'aplica_a'  => $p['aplica_a'],
                'hasta'     => $p['fecha_fin'],
                'horario'   => ($p['hora_inicio'] && $p['hora_fin']) ? substr($p['hora_inicio'], 0, 5) . '–' . substr($p['hora_fin'], 0, 5) : null,
            ];
        }, $rows);
    }
}
