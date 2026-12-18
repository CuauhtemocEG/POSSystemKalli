<?php
/**
 * SalesReport — Datos para la vista de Reportes.
 *
 * Reglas de negocio:
 *   - Una orden cobrada tiene estado 'cerrada' (no existe 'pagada').
 *   - Las fechas se toman de ordenes.creada_en.
 *   - Si una orden tiene pagos parciales (división de cuenta), los montos y métodos
 *     salen de pagos_parciales; si no, de ordenes.total / ordenes.metodo_pago.
 *   - Descuento total = subtotal - total; se separa en promociones, manual y otros
 *     (ver discountSummary).
 *   - La semana comercial va de lunes a domingo.
 *
 * Todas las consultas usan parámetros preparados y rangos semiabiertos
 * [desde 00:00, hasta+1 00:00) para aprovechar índices sobre creada_en.
 */

namespace POS\Reports;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

final class SalesReport
{
    public const PAID = 'cerrada';

    public const PAYMENT_LABELS = [
        'efectivo'      => 'Efectivo',
        'debito'        => 'Débito',
        'credito'       => 'Crédito',
        'transferencia' => 'Transferencia',
        'tarjeta'       => 'Tarjeta (anterior)',
    ];

    public const WEEKDAYS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

    private PDO $pdo;
    private DateTimeZone $tz;

    public function __construct(PDO $pdo, ?string $timezone = null)
    {
        $this->pdo = $pdo;
        $this->tz = new DateTimeZone($timezone ?? date_default_timezone_get());
    }

    // ── Fechas ─────────────────────────────────────────────

    /** Valida 'Y-m-d'; devuelve la fecha o $default */
    public static function validDate(?string $value, string $default): string
    {
        if ($value && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            [$y, $m, $d] = array_map('intval', explode('-', $value));
            if (checkdate($m, $d, $y)) {
                return $value;
            }
        }
        return $default;
    }

    public function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('today', $this->tz);
    }

    public function date(string $ymd): DateTimeImmutable
    {
        return new DateTimeImmutable($ymd, $this->tz);
    }

    /** Lunes de la semana que contiene $day */
    public function mondayOf(DateTimeImmutable $day): DateTimeImmutable
    {
        return $day->modify('-' . ((int)$day->format('N') - 1) . ' days')->setTime(0, 0);
    }

    /** [desde, hastaExclusivo] como strings DATETIME */
    private function bounds(string $from, string $to): array
    {
        $end = $this->date($to)->add(new DateInterval('P1D'));
        return [$from . ' 00:00:00', $end->format('Y-m-d') . ' 00:00:00'];
    }

    private function rows(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function row(string $sql, array $params = []): array
    {
        return $this->rows($sql, $params)[0] ?? [];
    }

    /**
     * Subconsulta de pagos: una fila por pago (orden completa o pago parcial).
     * Columnas: fecha, creada_en, metodo_pago, monto, orden_id
     * Usa 4 parámetros: desde, hasta, desde, hasta.
     */
    private function paymentsSql(): string
    {
        return "(
            SELECT DATE(o.creada_en) AS fecha, o.creada_en,
                   CONVERT(o.metodo_pago USING utf8mb4) COLLATE utf8mb4_general_ci AS metodo_pago,
                   o.total AS monto, o.id AS orden_id
            FROM ordenes o
            WHERE o.estado = '" . self::PAID . "' AND o.creada_en >= ? AND o.creada_en < ?
              AND NOT EXISTS (SELECT 1 FROM pagos_parciales ppx WHERE ppx.orden_id = o.id)
            UNION ALL
            SELECT DATE(o.creada_en) AS fecha, o.creada_en,
                   CONVERT(pp.metodo_pago USING utf8mb4) COLLATE utf8mb4_general_ci AS metodo_pago,
                   pp.monto, pp.orden_id
            FROM pagos_parciales pp
            JOIN ordenes o ON pp.orden_id = o.id
            WHERE o.estado = '" . self::PAID . "' AND o.creada_en >= ? AND o.creada_en < ?
        )";
    }

    // ── Totales ────────────────────────────────────────────

    /** Subtotal, total cobrado, descuento, órdenes y ticket promedio del rango */
    public function summary(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        $r = $this->row(
            "SELECT COUNT(*) AS ordenes,
                    COALESCE(SUM(total), 0) AS total,
                    COALESCE(SUM(COALESCE(subtotal, total)), 0) AS subtotal,
                    COALESCE(AVG(total), 0) AS ticket,
                    COUNT(DISTINCT mesa_id) AS mesas
             FROM ordenes
             WHERE estado = ? AND creada_en >= ? AND creada_en < ?",
            [self::PAID, $a, $b]
        );
        $r = array_map('floatval', $r + ['ordenes' => 0, 'total' => 0, 'subtotal' => 0, 'ticket' => 0, 'mesas' => 0]);
        $r['descuento'] = max(0, $r['subtotal'] - $r['total']);
        return $r;
    }

    public function openOrdersCount(): int
    {
        return (int)$this->pdo->query("SELECT COUNT(*) FROM ordenes WHERE estado = 'abierta'")->fetchColumn();
    }

    /** Totales por método de pago en el rango (todos los métodos conocidos, aunque estén en 0) */
    public function paymentMethods(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        $rows = $this->rows(
            "SELECT metodo_pago, COUNT(*) AS ordenes, SUM(monto) AS total,
                    AVG(monto) AS promedio, MIN(monto) AS minimo, MAX(monto) AS maximo
             FROM " . $this->paymentsSql() . " p
             WHERE metodo_pago IS NOT NULL AND metodo_pago <> ''
             GROUP BY metodo_pago",
            [$a, $b, $a, $b]
        );

        $out = [];
        foreach (self::PAYMENT_LABELS as $key => $label) {
            $out[$key] = ['metodo' => $key, 'nombre' => $label, 'ordenes' => 0, 'total' => 0.0, 'promedio' => 0.0, 'minimo' => 0.0, 'maximo' => 0.0];
        }
        foreach ($rows as $r) {
            $key = strtolower($r['metodo_pago']);
            $out[$key] = [
                'metodo'   => $key,
                'nombre'   => self::PAYMENT_LABELS[$key] ?? ucfirst($key),
                'ordenes'  => (int)$r['ordenes'],
                'total'    => (float)$r['total'],
                'promedio' => (float)$r['promedio'],
                'minimo'   => (float)$r['minimo'],
                'maximo'   => (float)$r['maximo'],
            ];
        }
        // 'tarjeta' es un método heredado: solo se muestra si tiene movimientos
        if ($out['tarjeta']['ordenes'] === 0) {
            unset($out['tarjeta']);
        }
        return $out;
    }

    /** Ventas y órdenes por día, rellenando los días sin ventas */
    public function dailySales(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        $rows = $this->rows(
            "SELECT DATE(creada_en) AS fecha, COUNT(*) AS ordenes, COALESCE(SUM(total), 0) AS total
             FROM ordenes WHERE estado = ? AND creada_en >= ? AND creada_en < ?
             GROUP BY DATE(creada_en)",
            [self::PAID, $a, $b]
        );
        $byDate = array_column($rows, null, 'fecha');

        $out = [];
        for ($d = $this->date($from), $end = $this->date($to); $d <= $end; $d = $d->add(new DateInterval('P1D'))) {
            $k = $d->format('Y-m-d');
            $out[] = [
                'fecha'   => $k,
                'ordenes' => (int)($byDate[$k]['ordenes'] ?? 0),
                'total'   => (float)($byDate[$k]['total'] ?? 0),
            ];
        }
        return $out;
    }

    /**
     * Comparativa semanal lunes–domingo: semana de $monday vs la anterior.
     * Devuelve días (ventas, órdenes, ticket) de ambas semanas, totales, variación
     * porcentual y métodos de pago de cada semana.
     */
    public function weekComparison(DateTimeImmutable $monday): array
    {
        $prevMonday = $monday->sub(new DateInterval('P7D'));
        $build = function (DateTimeImmutable $start): array {
            $from = $start->format('Y-m-d');
            $to = $start->add(new DateInterval('P6D'))->format('Y-m-d');
            $days = $this->dailySales($from, $to);
            foreach ($days as $i => &$day) {
                $day['dia'] = self::WEEKDAYS[$i];
                $day['ticket'] = $day['ordenes'] > 0 ? $day['total'] / $day['ordenes'] : 0;
            }
            unset($day);
            $total = array_sum(array_column($days, 'total'));
            $orders = array_sum(array_column($days, 'ordenes'));
            return [
                'desde'    => $from,
                'hasta'    => $to,
                'dias'     => $days,
                'total'    => $total,
                'ordenes'  => $orders,
                'ticket'   => $orders > 0 ? $total / $orders : 0,
                'metodos'  => $this->paymentMethods($from, $to),
                'hours'    => $this->hourlySales($from, $to),
            ];
        };

        $current = $build($monday);
        $previous = $build($prevMonday);

        $delta = static function (float $now, float $before): ?float {
            if ($before == 0.0) {
                return $now == 0.0 ? 0.0 : null; // null = sin base de comparación
            }
            return ($now - $before) / $before * 100;
        };

        return [
            'actual'   => $current,
            'anterior' => $previous,
            'variacion' => [
                'total'   => $delta($current['total'], $previous['total']),
                'ordenes' => $delta($current['ordenes'], $previous['ordenes']),
                'ticket'  => $delta($current['ticket'], $previous['ticket']),
            ],
        ];
    }

    /** Ventas por hora del día (0–23) */
    public function hourlySales(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        $rows = $this->rows(
            "SELECT HOUR(creada_en) AS hora, COUNT(*) AS ordenes, COALESCE(SUM(total), 0) AS total
             FROM ordenes WHERE estado = ? AND creada_en >= ? AND creada_en < ?
             GROUP BY HOUR(creada_en)",
            [self::PAID, $a, $b]
        );
        $out = array_fill(0, 24, ['ordenes' => 0, 'total' => 0.0]);
        foreach ($rows as $r) {
            $out[(int)$r['hora']] = ['ordenes' => (int)$r['ordenes'], 'total' => (float)$r['total']];
        }
        return $out;
    }

    // ── Productos, mesas, promociones ──────────────────────

    /** Más vendidos por unidades netas (cantidad - canceladas) */
    public function topProducts(string $from, string $to, int $limit = 10): array
    {
        [$a, $b] = $this->bounds($from, $to);
        $limit = max(1, min(50, $limit));
        return $this->rows(
            "SELECT p.nombre,
                    SUM(op.cantidad - COALESCE(op.cancelado, 0)) AS unidades,
                    SUM((op.cantidad - COALESCE(op.cancelado, 0)) * p.precio) AS ingresos
             FROM orden_productos op
             JOIN productos p ON op.producto_id = p.id
             JOIN ordenes o ON op.orden_id = o.id
             WHERE o.estado = ? AND o.creada_en >= ? AND o.creada_en < ?
             GROUP BY p.id, p.nombre
             HAVING unidades > 0
             ORDER BY unidades DESC, ingresos DESC
             LIMIT $limit",
            [self::PAID, $a, $b]
        );
    }

    public function salesByTable(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        return $this->rows(
            "SELECT m.nombre AS mesa, COUNT(o.id) AS ordenes, COALESCE(SUM(o.total), 0) AS total
             FROM ordenes o JOIN mesas m ON o.mesa_id = m.id
             WHERE o.estado = ? AND o.creada_en >= ? AND o.creada_en < ?
             GROUP BY o.mesa_id, m.nombre
             ORDER BY total DESC",
            [self::PAID, $a, $b]
        );
    }

    public function appliedPromotions(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        try {
            return $this->rows(
                "SELECT pr.nombre, pr.tipo,
                        COUNT(DISTINCT pa.orden_id) AS ordenes,
                        COALESCE(SUM(pa.descuento_aplicado), 0) AS descuento
                 FROM promociones_aplicadas pa
                 JOIN promociones pr ON pa.promocion_id = pr.id
                 JOIN ordenes o ON pa.orden_id = o.id
                 WHERE o.estado = ? AND o.creada_en >= ? AND o.creada_en < ?
                 GROUP BY pr.id, pr.nombre, pr.tipo
                 ORDER BY descuento DESC",
                [self::PAID, $a, $b]
            );
        } catch (Throwable $e) {
            return [];
        }
    }

    // ── Promociones y descuentos manuales ──────────────────
    //
    // El descuento total de una orden es subtotal − total. Se reparte en:
    //   - promociones:  lo registrado en promociones_aplicadas al cerrar la orden
    //   - manual:       subtotal × descuento_porcentaje_valor / 100 (mismo cálculo que
    //                   cerrar_orden.php y division_cuentas.php)
    //   - otros:        lo que queda (consumo de personal, cuentas divididas, ajustes)
    // Así promociones + manual + otros = descuento total, siempre.

    /** Descuento manual de una orden (alias de tabla: o) */
    private const MANUAL_SQL = "CASE WHEN o.aplicar_descuento_porcentaje = 1 AND o.descuento_porcentaje_valor > 0
            THEN ROUND(COALESCE(o.subtotal, o.total) * o.descuento_porcentaje_valor / 100, 2) ELSE 0 END";

    /** Descuento total de una orden (alias de tabla: o) */
    private const DISCOUNT_SQL = "GREATEST(COALESCE(o.subtotal, o.total) - o.total, 0)";

    /** Promociones registradas por orden; usa 2 parámetros: desde, hasta */
    private function promoByOrderSql(): string
    {
        return "(SELECT pa.orden_id, SUM(pa.descuento_aplicado) AS monto,
                        GROUP_CONCAT(DISTINCT pr.nombre ORDER BY pr.nombre SEPARATOR ', ') AS nombres
                 FROM promociones_aplicadas pa
                 JOIN promociones pr ON pr.id = pa.promocion_id
                 JOIN ordenes ox ON ox.id = pa.orden_id
                 WHERE ox.estado = '" . self::PAID . "' AND ox.creada_en >= ? AND ox.creada_en < ?
                 GROUP BY pa.orden_id)";
    }

    /**
     * Totales de descuentos del rango, separados por origen.
     * Claves: total, promo_ordenes, promo_monto, manual_ordenes, manual_monto, otros_ordenes, otros_monto
     */
    public function discountSummary(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        $empty = ['total' => 0.0, 'promo_ordenes' => 0, 'promo_monto' => 0.0, 'manual_ordenes' => 0,
                  'manual_monto' => 0.0, 'otros_ordenes' => 0, 'otros_monto' => 0.0];
        try {
            $r = $this->row(
                "SELECT COALESCE(SUM(d.descuento), 0) AS total,
                        COALESCE(SUM(d.promo > 0), 0) AS promo_ordenes,
                        COALESCE(SUM(d.promo), 0) AS promo_monto,
                        COALESCE(SUM(d.manual > 0), 0) AS manual_ordenes,
                        COALESCE(SUM(d.manual), 0) AS manual_monto,
                        COALESCE(SUM(d.descuento - d.promo - d.manual > 0.01), 0) AS otros_ordenes,
                        COALESCE(SUM(GREATEST(d.descuento - d.promo - d.manual, 0)), 0) AS otros_monto
                 FROM (
                     SELECT " . self::DISCOUNT_SQL . " AS descuento,
                            COALESCE(pa.monto, 0) AS promo,
                            " . self::MANUAL_SQL . " AS manual
                     FROM ordenes o
                     LEFT JOIN " . $this->promoByOrderSql() . " pa ON pa.orden_id = o.id
                     WHERE o.estado = ? AND o.creada_en >= ? AND o.creada_en < ?
                 ) d",
                [$a, $b, self::PAID, $a, $b]
            );
        } catch (Throwable $e) {
            error_log('[SalesReport] discountSummary: ' . $e->getMessage());
            return $empty;
        }
        $out = $empty;
        foreach ($empty as $k => $v) {
            $out[$k] = is_int($v) ? (int)($r[$k] ?? 0) : round((float)($r[$k] ?? 0), 2);
        }
        // Centavos de redondeo no cuentan como "otros"
        if ($out['otros_monto'] < 0.01) {
            $out['otros_monto'] = 0.0;
            $out['otros_ordenes'] = 0;
        }
        return $out;
    }

    /** Órdenes cobradas con promoción: una fila por orden con sus promociones */
    public function promotionOrders(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        try {
            return $this->rows(
                "SELECT o.id, o.codigo, o.creada_en, m.nombre AS mesa,
                        COALESCE(NULLIF(u.nombre_completo, ''), u.username) AS mesero,
                        pa.nombres AS promociones,
                        COALESCE(o.subtotal, o.total) AS subtotal,
                        pa.monto AS descuento,
                        o.total
                 FROM ordenes o
                 JOIN " . $this->promoByOrderSql() . " pa ON pa.orden_id = o.id
                 LEFT JOIN mesas m ON m.id = o.mesa_id
                 LEFT JOIN usuarios u ON u.id = o.usuario_id
                 WHERE o.estado = ? AND o.creada_en >= ? AND o.creada_en < ?
                 ORDER BY o.creada_en DESC",
                [$a, $b, self::PAID, $a, $b]
            );
        } catch (Throwable $e) {
            error_log('[SalesReport] promotionOrders: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Órdenes cobradas con descuento manual (%): una fila por orden.
     * "aplico" es quien activó el descuento (último registro DESCUENTO_MANUAL del historial).
     */
    public function manualDiscountOrders(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        try {
            return $this->rows(
                "SELECT o.id, o.codigo, o.creada_en, m.nombre AS mesa,
                        COALESCE(NULLIF(u.nombre_completo, ''), u.username) AS mesero,
                        o.descuento_porcentaje_valor AS porcentaje,
                        COALESCE(o.subtotal, o.total) AS subtotal,
                        " . self::MANUAL_SQL . " AS descuento,
                        o.total,
                        (SELECT COALESCE(NULLIF(ua.nombre_completo, ''), ua.username)
                           FROM historial_ordenes h JOIN usuarios ua ON ua.id = h.usuario_id
                          WHERE h.orden_id = o.id AND h.accion = 'DESCUENTO_MANUAL'
                          ORDER BY h.id DESC LIMIT 1) AS aplico
                 FROM ordenes o
                 LEFT JOIN mesas m ON m.id = o.mesa_id
                 LEFT JOIN usuarios u ON u.id = o.usuario_id
                 WHERE o.estado = ? AND o.creada_en >= ? AND o.creada_en < ?
                   AND o.aplicar_descuento_porcentaje = 1 AND o.descuento_porcentaje_valor > 0
                 ORDER BY o.creada_en DESC",
                [self::PAID, $a, $b]
            );
        } catch (Throwable $e) {
            error_log('[SalesReport] manualDiscountOrders: ' . $e->getMessage());
            return [];
        }
    }

    /** Descuentos manuales agrupados por porcentaje: porcentaje, ordenes, descuento */
    public function manualDiscountsByPercent(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        try {
            return $this->rows(
                "SELECT o.descuento_porcentaje_valor AS porcentaje,
                        COUNT(*) AS ordenes,
                        SUM(" . self::MANUAL_SQL . ") AS descuento
                 FROM ordenes o
                 WHERE o.estado = ? AND o.creada_en >= ? AND o.creada_en < ?
                   AND o.aplicar_descuento_porcentaje = 1 AND o.descuento_porcentaje_valor > 0
                 GROUP BY o.descuento_porcentaje_valor
                 ORDER BY o.descuento_porcentaje_valor",
                [self::PAID, $a, $b]
            );
        } catch (Throwable $e) {
            error_log('[SalesReport] manualDiscountsByPercent: ' . $e->getMessage());
            return [];
        }
    }

    /** Porcentaje legible: 10.00 → "10%", 12.50 → "12.5%" */
    public static function percentLabel($value): string
    {
        return rtrim(rtrim(number_format((float)$value, 2, '.', ''), '0'), '.') . '%';
    }

    /** Productos vendidos y cancelados agrupados por tipo (para el cierre del día) */
    public function productsByType(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        $sold = [];
        $cancelled = [];
        try {
            $rows = $this->rows(
                "SELECT COALESCE(t.nombre, 'Sin tipo') AS tipo, p.nombre,
                        SUM(op.cantidad - COALESCE(op.cancelado, 0)) AS vendidos,
                        SUM(COALESCE(op.cancelado, 0)) AS cancelados
                 FROM orden_productos op
                 JOIN productos p ON op.producto_id = p.id
                 LEFT JOIN type t ON p.type = t.id
                 JOIN ordenes o ON op.orden_id = o.id
                 WHERE o.estado = ? AND o.creada_en >= ? AND o.creada_en < ?
                 GROUP BY t.id, t.nombre, p.id, p.nombre
                 ORDER BY tipo, p.nombre",
                [self::PAID, $a, $b]
            );
            foreach ($rows as $r) {
                if ((int)$r['vendidos'] > 0) {
                    $sold[$r['tipo']][] = ['nombre' => $r['nombre'], 'cantidad' => (int)$r['vendidos']];
                }
                if ((int)$r['cancelados'] > 0) {
                    $cancelled[$r['tipo']][] = ['nombre' => $r['nombre'], 'cantidad' => (int)$r['cancelados']];
                }
            }
        } catch (Throwable $e) {
            // La tabla "type" puede no existir en instalaciones antiguas
        }
        return ['vendidos' => $sold, 'cancelados' => $cancelled];
    }

    // ── Órdenes ────────────────────────────────────────────

    public function openOrders(): array
    {
        return $this->rows(
            "SELECT o.id, o.codigo, o.mesa_id, m.nombre AS mesa, o.total, o.creada_en,
                    COUNT(op.id) AS productos,
                    TIMESTAMPDIFF(MINUTE, o.creada_en, NOW()) AS minutos
             FROM ordenes o
             JOIN mesas m ON o.mesa_id = m.id
             LEFT JOIN orden_productos op ON o.id = op.orden_id
             WHERE o.estado = 'abierta'
             GROUP BY o.id, o.codigo, o.mesa_id, m.nombre, o.total, o.creada_en
             ORDER BY o.creada_en ASC"
        );
    }

    /** Órdenes cerradas del rango, paginadas: ['rows' => [...], 'total' => n] */
    public function closedOrders(string $from, string $to, int $page, int $perPage = 10): array
    {
        [$a, $b] = $this->bounds($from, $to);
        $total = (int)$this->row(
            "SELECT COUNT(*) AS n FROM ordenes WHERE estado = ? AND creada_en >= ? AND creada_en < ?",
            [self::PAID, $a, $b]
        )['n'];

        $perPage = max(1, $perPage);
        $offset = (max(1, $page) - 1) * $perPage;
        $rows = $this->rows(
            "SELECT o.id, o.codigo, m.nombre AS mesa, o.total, o.metodo_pago, o.creada_en, o.cerrada_en,
                    TIMESTAMPDIFF(MINUTE, o.creada_en, o.cerrada_en) AS minutos,
                    (SELECT COUNT(*) FROM orden_productos op WHERE op.orden_id = o.id) AS productos,
                    (SELECT COUNT(*) FROM pagos_parciales pp WHERE pp.orden_id = o.id) AS pagos_parciales
             FROM ordenes o
             LEFT JOIN mesas m ON o.mesa_id = m.id
             WHERE o.estado = ? AND o.creada_en >= ? AND o.creada_en < ?
             ORDER BY COALESCE(o.cerrada_en, o.creada_en) DESC
             LIMIT $perPage OFFSET $offset",
            [self::PAID, $a, $b]
        );
        return ['rows' => $rows, 'total' => $total];
    }
    // ── Datos para los reportes PDF ───────────────────────

    /** Rango anterior de la misma duración, inmediatamente antes de [$from, $to] */
    public function previousRange(string $from, string $to): array
    {
        $start = $this->date($from);
        $days = (int)$start->diff($this->date($to))->days + 1;
        return [
            $start->sub(new DateInterval("P{$days}D"))->format("Y-m-d"),
            $start->sub(new DateInterval("P1D"))->format("Y-m-d"),
        ];
    }

    /** Indicadores operativos: comensales, duración de mesa y órdenes canceladas */
    public function operations(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        $r = $this->row(
            "SELECT COALESCE(SUM(CASE WHEN numero_personas > 0 THEN numero_personas END), 0) AS personas,
                    COALESCE(SUM(CASE WHEN numero_personas > 0 THEN total END), 0) AS venta_con_personas,
                    AVG(CASE WHEN cerrada_en IS NOT NULL AND cerrada_en > creada_en
                             THEN TIMESTAMPDIFF(MINUTE, creada_en, cerrada_en) END) AS minutos
             FROM ordenes WHERE estado = ? AND creada_en >= ? AND creada_en < ?",
            [self::PAID, $a, $b]
        );
        $c = $this->row(
            "SELECT COUNT(*) AS n FROM ordenes WHERE estado = \x27cancelada\x27 AND creada_en >= ? AND creada_en < ?",
            [$a, $b]
        );
        $personas = (int)($r["personas"] ?? 0);
        return [
            "personas"       => $personas,
            "por_persona"    => $personas > 0 ? (float)$r["venta_con_personas"] / $personas : 0.0,
            "minutos_mesa"   => $r["minutos"] !== null ? (float)$r["minutos"] : null,
            "canceladas"     => (int)($c["n"] ?? 0),
        ];
    }

    /**
     * Auditoría de cancelaciones del rango (por ordenes.creada_en).
     *   - ordenes: órdenes completas canceladas, importe no cobrado y cuántas sin registro
     *   - productos: unidades canceladas dentro de órdenes no canceladas
     *   - merma: unidades ya preparadas que se cancelaron (todas las órdenes)
     *   - lista: órdenes canceladas con motivo y quién
     *   - responsables: acciones de cancelación por usuario
     *   - motivos: motivos más frecuentes (extraídos de la bitácora)
     */
    public function cancellations(string $from, string $to, int $limit = 50): array
    {
        [$a, $b] = $this->bounds($from, $to);

        $ord = $this->row(
            "SELECT COUNT(*) AS n,
                    COALESCE(SUM(COALESCE(NULLIF(o.subtotal, 0),
                        (SELECT SUM(op.cancelado * p.precio) FROM orden_productos op JOIN productos p ON p.id = op.producto_id WHERE op.orden_id = o.id), 0)), 0) AS no_cobrado,
                    COALESCE(SUM(NOT EXISTS (SELECT 1 FROM historial_ordenes h WHERE h.orden_id = o.id AND h.accion = 'ORDEN_CANCELADA')), 0) AS sin_registro
             FROM ordenes o WHERE o.estado = 'cancelada' AND o.creada_en >= ? AND o.creada_en < ?",
            [$a, $b]
        );

        $prod = $this->row(
            "SELECT COALESCE(SUM(CASE WHEN o.estado <> 'cancelada' THEN op.cancelado END), 0) AS unidades,
                    COALESCE(SUM(CASE WHEN o.estado <> 'cancelada' THEN op.cancelado * p.precio END), 0) AS importe,
                    COALESCE(SUM(LEAST(COALESCE(op.preparado, 0), op.cancelado)), 0) AS merma_unidades,
                    COALESCE(SUM(LEAST(COALESCE(op.preparado, 0), op.cancelado) * p.precio), 0) AS merma
             FROM orden_productos op
             JOIN ordenes o ON o.id = op.orden_id
             JOIN productos p ON p.id = op.producto_id
             WHERE op.cancelado > 0 AND o.creada_en >= ? AND o.creada_en < ?",
            [$a, $b]
        );

        $lista = $this->rows(
            "SELECT o.id, o.codigo, m.nombre AS mesa, o.creada_en, o.cerrada_en,
                    COALESCE(NULLIF(uc.nombre_completo, ''), uc.username) AS cancelo,
                    COALESCE(NULLIF(o.subtotal, 0),
                        (SELECT SUM(op.cancelado * p.precio) FROM orden_productos op JOIN productos p ON p.id = op.producto_id WHERE op.orden_id = o.id), 0) AS no_cobrado,
                    (SELECT h.detalle FROM historial_ordenes h WHERE h.orden_id = o.id AND h.accion = 'ORDEN_CANCELADA' ORDER BY h.id DESC LIMIT 1) AS detalle
             FROM ordenes o
             LEFT JOIN mesas m ON m.id = o.mesa_id
             LEFT JOIN usuarios uc ON uc.id = o.cerrada_por_usuario_id
             WHERE o.estado = 'cancelada' AND o.creada_en >= ? AND o.creada_en < ?
             ORDER BY COALESCE(o.cerrada_en, o.creada_en) DESC
             LIMIT " . max(1, min(500, $limit)),
            [$a, $b]
        );

        $acciones = ['CANCELACION_AUTORIZADA', 'CANCELACION_DIRECTA', 'PRODUCTO_ELIMINADO', 'ORDEN_CANCELADA'];
        $in = implode(',', array_fill(0, count($acciones), '?'));
        $logs = $this->rows(
            "SELECT h.accion, h.detalle, COALESCE(NULLIF(u.nombre_completo, ''), u.username, 'Sin usuario') AS usuario
             FROM historial_ordenes h
             JOIN ordenes o ON o.id = h.orden_id
             LEFT JOIN usuarios u ON u.id = h.usuario_id
             WHERE h.accion IN ($in) AND o.creada_en >= ? AND o.creada_en < ?",
            array_merge($acciones, [$a, $b])
        );

        $responsables = [];
        $motivos = [];
        foreach ($logs as $l) {
            $u = $l['usuario'];
            $responsables[$u] ??= ['usuario' => $u, 'CANCELACION_AUTORIZADA' => 0, 'CANCELACION_DIRECTA' => 0, 'PRODUCTO_ELIMINADO' => 0, 'ORDEN_CANCELADA' => 0, 'total' => 0];
            $responsables[$u][$l['accion']]++;
            $responsables[$u]['total']++;
            if (preg_match('/Motivo:\s*(.+)$/su', (string)$l['detalle'], $m)) {
                $motivo = mb_strtolower(trim($m[1]));
                if ($motivo !== '' && $motivo !== '—') {
                    $motivos[$motivo] = ($motivos[$motivo] ?? 0) + 1;
                }
            }
        }
        usort($responsables, static fn($x, $y) => $y['total'] <=> $x['total']);
        arsort($motivos);

        return [
            'ordenes' => [
                'n' => (int)($ord['n'] ?? 0),
                'no_cobrado' => (float)($ord['no_cobrado'] ?? 0),
                'sin_registro' => (int)($ord['sin_registro'] ?? 0),
            ],
            'productos' => ['unidades' => (int)($prod['unidades'] ?? 0), 'importe' => (float)($prod['importe'] ?? 0)],
            'merma' => ['unidades' => (int)($prod['merma_unidades'] ?? 0), 'importe' => (float)($prod['merma'] ?? 0)],
            'lista' => $lista,
            'responsables' => array_values($responsables),
            'motivos' => array_slice($motivos, 0, 8, true),
        ];
    }

    /** Todas las órdenes cobradas del rango con mesa, mesero, comensales y descuento */
    public function ordersDetail(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        return $this->rows(
            "SELECT o.id, o.codigo, m.nombre AS mesa, o.creada_en, o.cerrada_en, o.numero_personas,
                    COALESCE(NULLIF(u.nombre_completo, \x27\x27), u.username, \x27—\x27) AS mesero,
                    o.metodo_pago, COALESCE(o.subtotal, o.total) AS subtotal, o.total,
                    TIMESTAMPDIFF(MINUTE, o.creada_en, o.cerrada_en) AS minutos,
                    (SELECT COALESCE(SUM(op.cantidad - COALESCE(op.cancelado, 0)), 0) FROM orden_productos op WHERE op.orden_id = o.id) AS piezas,
                    (SELECT COUNT(*) FROM pagos_parciales pp WHERE pp.orden_id = o.id) AS pagos_parciales
             FROM ordenes o
             LEFT JOIN mesas m ON o.mesa_id = m.id
             LEFT JOIN usuarios u ON o.usuario_id = u.id
             WHERE o.estado = ? AND o.creada_en >= ? AND o.creada_en < ?
             ORDER BY o.creada_en ASC",
            [self::PAID, $a, $b]
        );
    }

    /** Ventas por mesero (usuario que abrió la orden) */
    public function staffSales(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        return $this->rows(
            "SELECT COALESCE(NULLIF(u.nombre_completo, \x27\x27), u.username, \x27Sin asignar\x27) AS mesero,
                    COUNT(*) AS ordenes, COALESCE(SUM(o.total), 0) AS total, COALESCE(AVG(o.total), 0) AS ticket,
                    COALESCE(SUM(CASE WHEN o.numero_personas > 0 THEN o.numero_personas END), 0) AS personas
             FROM ordenes o LEFT JOIN usuarios u ON o.usuario_id = u.id
             WHERE o.estado = ? AND o.creada_en >= ? AND o.creada_en < ?
             GROUP BY o.usuario_id, mesero
             ORDER BY total DESC",
            [self::PAID, $a, $b]
        );
    }

    /**
     * Desempeño de todos los productos del catálogo en el rango (incluye los que no se vendieron).
     * importe = unidades netas × precio de lista actual.
     */
    public function productPerformance(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        $typeJoin = "LEFT JOIN type t ON p.type = t.id";
        $typeCol = "COALESCE(t.nombre, \x27Sin tipo\x27)";
        try {
            $this->pdo->query("SELECT 1 FROM type LIMIT 1");
        } catch (Throwable $e) {
            $typeJoin = "";
            $typeCol = "\x27Sin tipo\x27";
        }
        return $this->rows(
            "SELECT p.id, p.nombre, p.precio, $typeCol AS tipo,
                    COALESCE(s.unidades, 0) AS unidades, COALESCE(s.cancelados, 0) AS cancelados,
                    COALESCE(s.unidades, 0) * p.precio AS importe, COALESCE(s.ordenes, 0) AS ordenes
             FROM productos p
             $typeJoin
             LEFT JOIN (
                 SELECT op.producto_id,
                        SUM(op.cantidad - COALESCE(op.cancelado, 0)) AS unidades,
                        SUM(COALESCE(op.cancelado, 0)) AS cancelados,
                        COUNT(DISTINCT op.orden_id) AS ordenes
                 FROM orden_productos op JOIN ordenes o ON op.orden_id = o.id
                 WHERE o.estado = ? AND o.creada_en >= ? AND o.creada_en < ?
                 GROUP BY op.producto_id
             ) s ON s.producto_id = p.id
             ORDER BY importe DESC, unidades DESC, p.nombre",
            [self::PAID, $a, $b]
        );
    }

    /** Desglose de descuentos: promociones, descuento manual (%) y consumo de personal */
    public function discountBreakdown(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        $r = $this->row(
            "SELECT COUNT(*) AS ordenes,
                    SUM(CASE WHEN COALESCE(subtotal, total) > total THEN 1 ELSE 0 END) AS con_descuento,
                    COALESCE(AVG(CASE WHEN COALESCE(subtotal, total) > total THEN total END), 0) AS ticket_con,
                    COALESCE(AVG(CASE WHEN COALESCE(subtotal, total) <= total THEN total END), 0) AS ticket_sin,
                    SUM(CASE WHEN aplicar_descuento_porcentaje = 1 THEN 1 ELSE 0 END) AS manual_ordenes,
                    COALESCE(SUM(CASE WHEN aplicar_descuento_porcentaje = 1 THEN COALESCE(subtotal, total) * descuento_porcentaje_valor / 100 END), 0) AS manual_monto,
                    SUM(CASE WHEN es_personal = 1 THEN 1 ELSE 0 END) AS personal_ordenes,
                    COALESCE(SUM(CASE WHEN es_personal = 1 THEN total END), 0) AS personal_total
             FROM ordenes WHERE estado = ? AND creada_en >= ? AND creada_en < ?",
            [self::PAID, $a, $b]
        );
        return array_map("floatval", $r + ["ordenes" => 0]);
    }

    /** Descuento por día (promociones + manuales) */
    public function dailyDiscounts(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        $rows = $this->rows(
            "SELECT DATE(creada_en) AS fecha, COALESCE(SUM(GREATEST(COALESCE(subtotal, total) - total, 0)), 0) AS descuento
             FROM ordenes WHERE estado = ? AND creada_en >= ? AND creada_en < ?
             GROUP BY DATE(creada_en)",
            [self::PAID, $a, $b]
        );
        $by = array_column($rows, "descuento", "fecha");
        $out = [];
        for ($d = $this->date($from), $end = $this->date($to); $d <= $end; $d = $d->add(new DateInterval("P1D"))) {
            $out[] = ["fecha" => $d->format("Y-m-d"), "descuento" => (float)($by[$d->format("Y-m-d")] ?? 0)];
        }
        return $out;
    }

    /** Promociones activas que no se aplicaron en el rango */
    public function unusedPromotions(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        try {
            return $this->rows(
                "SELECT pr.nombre, pr.tipo, pr.valor FROM promociones pr
                 WHERE pr.activa = 1 AND NOT EXISTS (
                     SELECT 1 FROM promociones_aplicadas pa JOIN ordenes o ON pa.orden_id = o.id
                     WHERE pa.promocion_id = pr.id AND o.estado = ? AND o.creada_en >= ? AND o.creada_en < ?
                 ) ORDER BY pr.nombre",
                [self::PAID, $a, $b]
            );
        } catch (Throwable $e) {
            return [];
        }
    }
}
