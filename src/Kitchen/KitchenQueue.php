<?php
/**
 * KitchenQueue — Cola de preparación para las comanderas (cocina, bar, desayunos).
 *
 * Devuelve las órdenes abiertas con productos confirmados pendientes de preparar
 * en un área, agrupados por orden (una "comanda" por orden) con variedades, notas,
 * mesero, personas y antigüedad. También marca las unidades con cancelación
 * pendiente para que el área no las prepare.
 */

namespace POS\Kitchen;

use PDO;

final class KitchenQueue
{
    /** área de la comandera => categoría de producto */
    public const AREAS = [
        'cocina'    => 'comidas',
        'bar'       => 'bebidas',
        'desayunos' => 'desayunos',
    ];

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public static function categoryFor(string $area): ?string
    {
        return self::AREAS[$area] ?? null;
    }

    /**
     * @return array{area:string, generado:string, ordenes:array, totales:array}
     */
    public function queue(string $area): array
    {
        $categoria = self::categoryFor($area);
        if ($categoria === null) {
            throw new \InvalidArgumentException('Área inválida');
        }

        $stmt = $this->pdo->prepare("
            SELECT o.id AS orden_id, o.codigo, o.creada_en, o.numero_personas, o.es_personal,
                   TIMESTAMPDIFF(MINUTE, o.creada_en, NOW()) AS minutos_orden,
                   m.id AS mesa_id, m.nombre AS mesa, m.es_para_llevar,
                   COALESCE(u.nombre_completo, u.username) AS mesero,
                   op.id AS op_id, op.producto_id, COALESCE(op.item_index, 1) AS item_index,
                   COALESCE(op.cantidad, 0) AS cantidad,
                   COALESCE(op.preparado, 0) AS preparado,
                   COALESCE(op.cancelado, 0) AS cancelado,
                   COALESCE(op.pendiente_cancelacion, 0) AS pendiente_cancelacion,
                   COALESCE(op.nota_adicional, '') AS nota,
                   p.nombre AS producto,
                   COALESCE(t.nombre, '') AS tipo
            FROM orden_productos op
            JOIN ordenes o ON op.orden_id = o.id
            JOIN mesas m ON o.mesa_id = m.id
            JOIN productos p ON op.producto_id = p.id
            LEFT JOIN type t ON p.type = t.id
            LEFT JOIN usuarios u ON o.usuario_id = u.id
            WHERE o.estado = 'abierta'
              AND p.categoria = ?
              AND op.estado != 'eliminado'
              AND COALESCE(op.confirmado, 1) = 1
              AND (
                    (COALESCE(op.cantidad,0) - COALESCE(op.preparado,0) - COALESCE(op.cancelado,0) - COALESCE(op.pendiente_cancelacion,0)) > 0
                 OR COALESCE(op.pendiente_cancelacion, 0) > 0
              )
            ORDER BY o.creada_en ASC, o.id ASC, op.id ASC
        ");
        $stmt->execute([$categoria]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $variedades = $this->varieties(array_values(array_unique(array_column($rows, 'orden_id'))));

        $ordenes = [];
        $porProducto = [];
        $totalPiezas = 0;
        $totalCancel = 0;

        foreach ($rows as $r) {
            $oid = (int)$r['orden_id'];
            if (!isset($ordenes[$oid])) {
                $ordenes[$oid] = [
                    'orden_id'     => $oid,
                    'codigo'       => $r['codigo'],
                    'mesa_id'      => (int)$r['mesa_id'],
                    'mesa'         => $r['mesa'],
                    'para_llevar'  => (bool)$r['es_para_llevar'],
                    'mesero'       => $r['mesero'] ?: 'Sin asignar',
                    'personas'     => (int)$r['numero_personas'],
                    'personal'     => (bool)$r['es_personal'],
                    'creada_en'    => $r['creada_en'],
                    'minutos'      => (int)$r['minutos_orden'],
                    'items'        => [],
                    'piezas'       => 0,
                    'preparadas'   => 0,
                ];
            }

            $faltan = max(0, (int)$r['cantidad'] - (int)$r['preparado'] - (int)$r['cancelado'] - (int)$r['pendiente_cancelacion']);
            $key = $oid . ':' . $r['producto_id'] . ':' . $r['item_index'];
            $vars = $variedades[$key] ?? [];

            $ordenes[$oid]['items'][] = [
                'op_id'                 => (int)$r['op_id'],
                'producto'              => $r['producto'],
                'tipo'                  => $r['tipo'],
                'cantidad'              => (int)$r['cantidad'],
                'preparado'             => (int)$r['preparado'],
                'faltan'                => $faltan,
                'pendiente_cancelacion' => (int)$r['pendiente_cancelacion'],
                'nota'                  => trim($r['nota']),
                'variedades'            => $vars,
            ];
            $ordenes[$oid]['piezas'] += $faltan;
            $ordenes[$oid]['preparadas'] += (int)$r['preparado'];
            $totalPiezas += $faltan;
            $totalCancel += (int)$r['pendiente_cancelacion'];

            // Agregado por producto + variedades (para preparar en lote)
            if ($faltan > 0) {
                $varLabel = implode(' · ', array_map(static fn($v) => $v['opcion'], $vars));
                $pk = $r['producto'] . '|' . $varLabel;
                if (!isset($porProducto[$pk])) {
                    $porProducto[$pk] = ['producto' => $r['producto'], 'variante' => $varLabel, 'tipo' => $r['tipo'], 'piezas' => 0, 'mesas' => [], 'notas' => 0];
                }
                $porProducto[$pk]['piezas'] += $faltan;
                $porProducto[$pk]['mesas'][$r['mesa']] = ($porProducto[$pk]['mesas'][$r['mesa']] ?? 0) + $faltan;
                if (trim($r['nota']) !== '') {
                    $porProducto[$pk]['notas']++;
                }
            }
        }

        // Comandas que solo tienen cancelaciones pendientes también se muestran (avisan al área)
        $ordenes = array_values($ordenes);
        $porProducto = array_values($porProducto);
        usort($porProducto, static fn($a, $b) => $b['piezas'] <=> $a['piezas']);
        foreach ($porProducto as &$p) {
            $mesas = [];
            foreach ($p['mesas'] as $mesa => $n) {
                $mesas[] = ['mesa' => $mesa, 'piezas' => $n];
            }
            $p['mesas'] = $mesas;
        }
        unset($p);

        return [
            'area'      => $area,
            'generado'  => date('c'),
            'ordenes'   => $ordenes,
            'productos' => $porProducto,
            'totales'   => [
                'comandas'      => count($ordenes),
                'piezas'        => $totalPiezas,
                'cancelaciones' => $totalCancel,
                'mesas'         => count(array_unique(array_column($ordenes, 'mesa_id'))),
            ],
        ];
    }

    /** Variedades de todas las órdenes indicadas, indexadas por "orden:producto:item" */
    private function varieties(array $orderIds): array
    {
        if (!$orderIds) {
            return [];
        }
        $in = implode(',', array_fill(0, count($orderIds), '?'));
        $stmt = $this->pdo->prepare("
            SELECT orden_id, producto_id, item_index, grupo_nombre, opcion_nombre
            FROM orden_producto_variedades
            WHERE orden_id IN ($in)
            ORDER BY id
        ");
        $stmt->execute($orderIds);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $v) {
            $out[$v['orden_id'] . ':' . $v['producto_id'] . ':' . $v['item_index']][] = [
                'grupo'  => $v['grupo_nombre'],
                'opcion' => $v['opcion_nombre'],
            ];
        }
        return $out;
    }
}
