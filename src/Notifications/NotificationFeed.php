<?php
/**
 * NotificationFeed — Alertas operativas según el rol del usuario.
 *
 * Cada alerta tiene un id estable: el navegador avisa (toast, sonido, notificación
 * del sistema) solo cuando aparece un id que no había visto. Los ids que incluyen
 * un contador (p. ej. "listo-148-5") generan un aviso nuevo cada vez que el número sube.
 *
 * Tipos:
 *   cancelacion  Solicitud de cancelación por autorizar (caduca a los 10 min)
 *   listo        Productos marcados como preparados en una orden abierta
 *   sin_enviar   Productos capturados que no se han enviado a preparación
 *   demora       Orden abierta por más de NOTIF_DELAY_MINUTES (.env)
 */

namespace POS\Notifications;

use PDO;
use Throwable;

final class NotificationFeed
{

    private PDO $pdo;

    /** @var callable(string,string):bool */
    private $can;

    public function __construct(PDO $pdo, callable $can)
    {
        $this->pdo = $pdo;
        $this->can = $can;
    }

    private function can(string $module, string $action = 'ver'): bool
    {
        return (bool)($this->can)($module, $action);
    }

    public function items(): array
    {
        $items = [];
        if ($this->can('configuracion')) {
            $items = array_merge($items, $this->cancellations());
        }
        if ($this->can('mesas')) {
            $items = array_merge($items, $this->readyItems(), $this->delayed());
        }
        if ($this->can('ordenes', 'crear')) {
            $items = array_merge($items, $this->unsent());
        }
        usort($items, static fn($a, $b) => [$b['prioridad'], $b['ts']] <=> [$a['prioridad'], $a['ts']]);
        return $items;
    }

    private function cancellations(): array
    {
        try {
            $rows = $this->pdo->query("
                SELECT c.id, c.cantidad_solicitada, c.razon, c.fecha_creacion,
                       GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), c.fecha_expiracion)) AS restantes,
                       p.nombre AS producto, m.nombre AS mesa,
                       COALESCE(u.nombre_completo, u.username) AS solicitante
                FROM codigos_cancelacion c
                JOIN productos p ON c.producto_id = p.id
                JOIN ordenes o ON c.orden_id = o.id
                JOIN mesas m ON o.mesa_id = m.id
                LEFT JOIN usuarios u ON c.solicitado_por = u.id
                WHERE c.usado = 0
                  AND c.fecha_expiracion > NOW()
                ORDER BY c.fecha_creacion ASC
            ")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }

        return array_map(static fn(array $r) => [
            'id'        => 'cancelacion-' . $r['id'],
            'tipo'      => 'cancelacion',
            'nivel'     => 'danger',
            'prioridad' => 3,
            'icono'     => 'bi-slash-circle',
            'titulo'    => 'Cancelación por autorizar',
            'mensaje'   => sprintf('%s · %d × %s%s', $r['mesa'], (int)$r['cantidad_solicitada'], $r['producto'], $r['solicitante'] ? ' · pide ' . $r['solicitante'] : ''),
            'detalle'   => $r['razon'] ?: null,
            'expira'    => (int)$r['restantes'],
            'url'       => 'index.php?page=autorizaciones',
            'ts'        => strtotime($r['fecha_creacion']),
        ], $rows);
    }

    private function readyItems(): array
    {
        // Productos con unidades preparadas en órdenes abiertas, con sus variedades
        $rows = $this->pdo->query("
            SELECT o.id AS orden_id, o.mesa_id, m.nombre AS mesa,
                   op.id AS op_id, op.producto_id, COALESCE(op.item_index, 1) AS item_index,
                   p.nombre AS producto, p.categoria,
                   COALESCE(op.preparado, 0) AS listos,
                   GREATEST(COALESCE(op.cantidad,0) - COALESCE(op.cancelado,0), 0) AS piezas,
                   (SELECT GROUP_CONCAT(v.opcion_nombre ORDER BY v.id SEPARATOR ' · ')
                      FROM orden_producto_variedades v
                     WHERE v.orden_id = o.id AND v.producto_id = op.producto_id
                       AND v.item_index = COALESCE(op.item_index, 1)) AS variante
            FROM ordenes o
            JOIN mesas m ON o.mesa_id = m.id
            JOIN orden_productos op ON op.orden_id = o.id AND op.estado != 'eliminado'
            JOIN productos p ON op.producto_id = p.id
            WHERE o.estado = 'abierta'
            ORDER BY o.id, op.id
        ")->fetchAll(PDO::FETCH_ASSOC);

        $areas = ['comidas' => 'Cocina', 'bebidas' => 'Bar', 'desayunos' => 'Desayunos'];
        $orders = [];
        foreach ($rows as $r) {
            $oid = (int)$r['orden_id'];
            $orders[$oid] = $orders[$oid] ?? ['mesa' => $r['mesa'], 'mesa_id' => (int)$r['mesa_id'], 'listos' => 0, 'piezas' => 0, 'productos' => []];
            $orders[$oid]['listos'] += (int)$r['listos'];
            $orders[$oid]['piezas'] += (int)$r['piezas'];
            if ((int)$r['listos'] > 0) {
                $orders[$oid]['productos'][] = [
                    'op'       => (int)$r['op_id'],
                    'nombre'   => $r['producto'],
                    'variante' => $r['variante'] ?: null,
                    'area'     => $areas[$r['categoria']] ?? null,
                    'listos'   => (int)$r['listos'],
                    'piezas'   => (int)$r['piezas'],
                ];
            }
        }

        $items = [];
        foreach ($orders as $oid => $o) {
            if ($o['listos'] === 0) {
                continue;
            }
            $todo = $o['listos'] >= $o['piezas'];
            // Resumen agrupado por producto + variante: "2 × Pozole Grande (Rojo)"
            $resumen = [];
            foreach ($o['productos'] as $p) {
                $k = $p['nombre'] . '|' . $p['variante'];
                $resumen[$k] = ($resumen[$k] ?? ['nombre' => $p['nombre'], 'variante' => $p['variante'], 'n' => 0]);
                $resumen[$k]['n'] += $p['listos'];
            }
            $texto = implode(', ', array_map(
                static fn($r) => $r['n'] . ' × ' . $r['nombre'] . ($r['variante'] ? ' (' . $r['variante'] . ')' : ''),
                array_values($resumen)
            ));

            $items[] = [
                'id'        => 'listo-' . $oid . '-' . $o['listos'],
                'grupo'     => 'listo-' . $oid,
                'tipo'      => 'listo',
                'nivel'     => 'success',
                'prioridad' => 2,
                'icono'     => 'bi-cup-hot',
                'titulo'    => ($todo ? 'Orden completa para servir' : 'Listo para servir') . ' · ' . $o['mesa'],
                'mensaje'   => 'Recoger en barra',
                'avance'    => sprintf('%d de %d piezas listas', $o['listos'], $o['piezas']),
                'productos' => $o['productos'],
                'url'       => 'index.php?page=mesa&id=' . $o['mesa_id'],
                'ts'        => time(),
                'silencioso_inicial' => true, // no avisar de lo que ya estaba listo al abrir la app
            ];
        }
        return $items;
    }

    private function delayed(): array
    {
        $stmt = $this->pdo->prepare("
            SELECT o.id, o.mesa_id, m.nombre AS mesa, o.creada_en,
                   TIMESTAMPDIFF(MINUTE, o.creada_en, NOW()) AS minutos
            FROM ordenes o JOIN mesas m ON o.mesa_id = m.id
            WHERE o.estado = 'abierta' AND o.creada_en <= NOW() - INTERVAL ? MINUTE
            ORDER BY o.creada_en ASC
        ");
        $stmt->execute([\NOTIF_DELAY_MINUTES]);

        return array_map(static function (array $r) {
            $min = (int)$r['minutos'];
            $label = $min >= 60 ? intdiv($min, 60) . ' h ' . ($min % 60) . ' min' : $min . ' min';
            return [
                'id'        => 'demora-' . $r['id'],
                'tipo'      => 'demora',
                'nivel'     => 'warning',
                'prioridad' => 1,
                'icono'     => 'bi-hourglass-split',
                'titulo'    => 'Mesa con mucho tiempo abierta',
                'mensaje'   => $r['mesa'] . ' · ' . $label,
                'url'       => 'index.php?page=mesa&id=' . (int)$r['mesa_id'],
                'ts'        => strtotime($r['creada_en']),
            ];
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    private function unsent(): array
    {
        $rows = $this->pdo->query("
            SELECT o.id, o.mesa_id, m.nombre AS mesa, SUM(COALESCE(op.cantidad, 0)) AS piezas
            FROM ordenes o
            JOIN mesas m ON o.mesa_id = m.id
            JOIN orden_productos op ON op.orden_id = o.id
            WHERE o.estado = 'abierta' AND COALESCE(op.confirmado, 1) = 0 AND op.estado != 'eliminado'
            GROUP BY o.id, o.mesa_id, m.nombre
        ")->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => [
            'id'        => 'sin_enviar-' . $r['id'] . '-' . (int)$r['piezas'],
            'tipo'      => 'sin_enviar',
            'nivel'     => 'info',
            'prioridad' => 1,
            'icono'     => 'bi-send-exclamation',
            'titulo'    => 'Productos sin enviar a preparación',
            'mensaje'   => sprintf('%s · %d por enviar', $r['mesa'], (int)$r['piezas']),
            'url'       => 'index.php?page=mesa&id=' . (int)$r['mesa_id'],
            'ts'        => time(),
            'silencioso_inicial' => true,
        ], $rows);
    }
}
