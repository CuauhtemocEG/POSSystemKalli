<?php
/**
 * ReportBuilder — Arma los reportes PDF a partir de SalesReport.
 *
 * Reportes:
 *   ventas       Resumen ejecutivo: KPIs vs período anterior, hallazgos, tendencia,
 *                día de la semana, horas pico, métodos de pago, productos y mesas.
 *   productos    Productos y corte de caja: corte por método, categorías, análisis ABC
 *                (Pareto 80/15/5), productos sin venta y cancelaciones.
 *   ordenes      Detalle de órdenes cobradas (horizontal), por mesero y por método.
 *   promociones  Promociones y descuentos: impacto en ticket, promociones usadas y sin uso.
 *
 * Los números salen de las mismas consultas que la vista de Reportes, para que
 * el PDF y la pantalla siempre coincidan.
 */

namespace POS\Reports\Pdf;

use DateTimeImmutable;
use POS\Reports\SalesReport;

final class ReportBuilder
{
    public const TYPES = [
        'ventas'      => ['Resumen ejecutivo de ventas', 'Reporte-ventas'],
        'productos'   => ['Productos y corte de caja', 'Reporte-productos'],
        'ordenes'     => ['Órdenes del período', 'Reporte-ordenes'],
        'promociones' => ['Promociones y descuentos', 'Reporte-promociones'],
    ];

    private const DAYS = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
    private const DAYS_SHORT = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

    private SalesReport $r;
    private string $from;
    private string $to;
    private array $options;

    public function __construct(SalesReport $report, string $from, string $to, array $options)
    {
        $this->r = $report;
        $this->from = $from;
        $this->to = $to;
        $this->options = $options;
    }

    public function build(string $type): ReportPdf
    {
        [$title] = self::TYPES[$type];
        $pdf = new ReportPdf($title, $this->periodLabel(), $this->options + [
            'orientation' => $type === 'ordenes' ? 'L' : 'P',
        ]);
        $pdf->AddPage();
        match ($type) {
            'productos'   => $this->productos($pdf),
            'ordenes'     => $this->ordenes($pdf),
            'promociones' => $this->promociones($pdf),
            default       => $this->ventas($pdf),
        };
        return $pdf;
    }

    // ── Helpers ─────────────────────────────────────────────

    private function days(): int
    {
        return (int)(new DateTimeImmutable($this->from))->diff(new DateTimeImmutable($this->to))->days + 1;
    }

    private function periodLabel(): string
    {
        $f = new DateTimeImmutable($this->from);
        if ($this->from === $this->to) {
            return self::DAYS[(int)$f->format('N') - 1] . ' ' . $f->format('d/m/Y');
        }
        $n = $this->days();
        return 'Del ' . $f->format('d/m/Y') . ' al ' . (new DateTimeImmutable($this->to))->format('d/m/Y') . "  ·  $n días";
    }

    private static function shortRange(string $a, string $b): string
    {
        return $a === $b ? date('d/m/Y', strtotime($a)) : date('d/m', strtotime($a)) . '–' . date('d/m/Y', strtotime($b));
    }

    private static function delta(float $now, float $before): ?float
    {
        if ($before == 0.0) {
            return $now == 0.0 ? 0.0 : null;
        }
        return ($now - $before) / $before * 100;
    }

    private static function minutes(?float $m): string
    {
        if ($m === null) {
            return '—';
        }
        $m = (int)round($m);
        return $m >= 60 ? intdiv($m, 60) . ' h ' . str_pad((string)($m % 60), 2, '0', STR_PAD_LEFT) . ' min' : $m . ' min';
    }

    private static function hour(int $h): string
    {
        return str_pad((string)$h, 2, '0', STR_PAD_LEFT) . ':00';
    }

    private static function dayName(string $ymd, bool $short = false): string
    {
        $n = (int)date('N', strtotime($ymd)) - 1;
        return ($short ? self::DAYS_SHORT[$n] : self::DAYS[$n]) . ' ' . date('d/m', strtotime($ymd));
    }

    /** Agrupa la venta diaria en días, semanas o meses según la longitud del rango */
    private function trend(array $daily): array
    {
        $n = count($daily);
        if ($n <= 45) {
            return [
                'title'  => 'Venta por día',
                'labels' => array_map(fn($d) => $n <= 10 ? self::dayName($d['fecha'], true) : date('d/m', strtotime($d['fecha'])), $daily),
                'values' => array_column($daily, 'total'),
            ];
        }
        $byMonth = $n > 180;
        $buckets = [];
        foreach ($daily as $d) {
            $t = strtotime($d['fecha']);
            $key = $byMonth ? date('Y-m', $t) : date('Y-m-d', strtotime('monday this week', $t));
            $buckets[$key] = ($buckets[$key] ?? 0) + $d['total'];
        }
        $months = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
        return [
            'title'  => $byMonth ? 'Venta por mes' : 'Venta por semana (lunes a domingo)',
            'labels' => array_map(fn($k) => $byMonth ? $months[(int)substr($k, 5, 2) - 1] . ' ' . substr($k, 2, 2) : date('d/m', strtotime($k)), array_keys($buckets)),
            'values' => array_values($buckets),
        ];
    }

    /** Promedios por día de la semana */
    private function weekdayStats(array $daily): array
    {
        $out = array_fill(0, 7, ['dias' => 0, 'total' => 0.0, 'ordenes' => 0]);
        foreach ($daily as $d) {
            $i = (int)date('N', strtotime($d['fecha'])) - 1;
            $out[$i]['dias']++;
            $out[$i]['total'] += $d['total'];
            $out[$i]['ordenes'] += $d['ordenes'];
        }
        foreach ($out as $i => &$w) {
            $w['dia'] = self::DAYS[$i];
            $w['promedio'] = $w['dias'] ? $w['total'] / $w['dias'] : 0;
            $w['ordenes_prom'] = $w['dias'] ? $w['ordenes'] / $w['dias'] : 0;
            $w['ticket'] = $w['ordenes'] ? $w['total'] / $w['ordenes'] : 0;
        }
        return $out;
    }

    /** Ventana de 3 horas con más venta: [inicio, participación %] */
    private static function peakWindow(array $hourly, float $total): array
    {
        $best = [0, 0.0];
        for ($h = 0; $h <= 21; $h++) {
            $s = $hourly[$h]['total'] + $hourly[$h + 1]['total'] + $hourly[$h + 2]['total'];
            if ($s > $best[1]) {
                $best = [$h, $s];
            }
        }
        return [$best[0], $total > 0 ? $best[1] / $total * 100 : 0];
    }

    private function emptyNotice(ReportPdf $pdf): void
    {
        $pdf->insights([
            'No hay órdenes cobradas en este período.',
            'Elige otro rango de fechas en Reportes para generar el análisis.',
        ], 'Sin ventas');
    }

    // ── Resumen ejecutivo de ventas ─────────────────────────

    private function ventas(ReportPdf $pdf): void
    {
        $r = $this->r;
        [$pf, $pt] = $r->previousRange($this->from, $this->to);
        $s = $r->summary($this->from, $this->to);
        $p = $r->summary($pf, $pt);
        $ops = $r->operations($this->from, $this->to);
        $opsPrev = $r->operations($pf, $pt);
        $methods = array_filter($r->paymentMethods($this->from, $this->to), fn($m) => $m['ordenes'] > 0);
        $daily = $r->dailySales($this->from, $this->to);
        $hourly = $r->hourlySales($this->from, $this->to);
        $products = $r->topProducts($this->from, $this->to, 10);
        $allProducts = array_filter($r->productPerformance($this->from, $this->to), fn($x) => $x['unidades'] > 0);
        $tables = $r->salesByTable($this->from, $this->to);
        $prevLabel = 'vs ' . self::shortRange($pf, $pt);

        $pdf->kpis([
            ['label' => 'Venta neta cobrada', 'value' => ReportPdf::money($s['total']), 'delta' => self::delta($s['total'], $p['total']), 'hint' => $prevLabel],
            ['label' => 'Órdenes cobradas', 'value' => number_format($s['ordenes']), 'delta' => self::delta($s['ordenes'], $p['ordenes']), 'hint' => $prevLabel, 'accent' => ReportPdf::WARN],
            ['label' => 'Ticket promedio', 'value' => ReportPdf::money($s['ticket']), 'delta' => self::delta($s['ticket'], $p['ticket']), 'hint' => $prevLabel, 'accent' => ReportPdf::VIOLET],
            ['label' => 'Venta por persona', 'value' => $ops['personas'] ? ReportPdf::money($ops['por_persona']) : '—', 'delta' => $ops['personas'] && $opsPrev['personas'] ? self::delta($ops['por_persona'], $opsPrev['por_persona']) : null, 'hint' => number_format($ops['personas']) . ' comensales', 'accent' => ReportPdf::GOOD],
        ]);
        $pdf->kpis([
            ['label' => 'Venta bruta', 'value' => ReportPdf::money($s['subtotal']), 'hint' => 'Precio de lista de lo cobrado'],
            ['label' => 'Descuentos otorgados', 'value' => ReportPdf::money($s['descuento']), 'hint' => ReportPdf::pct($s['subtotal'] > 0 ? $s['descuento'] / $s['subtotal'] * 100 : 0) . ' de la venta bruta', 'accent' => ReportPdf::BAD],
            ['label' => 'Tiempo promedio de mesa', 'value' => self::minutes($ops['minutos_mesa']), 'hint' => 'De abrir a cobrar', 'accent' => ReportPdf::MUTED],
            ['label' => 'Órdenes canceladas', 'value' => number_format($ops['canceladas']), 'hint' => $ops['canceladas'] ? 'Revisar motivos' : 'Sin cancelaciones', 'accent' => $ops['canceladas'] ? ReportPdf::BAD : ReportPdf::GOOD],
        ]);

        if ($s['ordenes'] == 0) {
            $this->emptyNotice($pdf);
            return;
        }

        // Hallazgos
        $ins = [];
        $d = self::delta($s['total'], $p['total']);
        if ($d === null) {
            $ins[] = 'No hubo ventas en el período anterior (' . self::shortRange($pf, $pt) . '), por lo que no hay base de comparación.';
        } else {
            $ins[] = sprintf('La venta neta %s %s frente al período anterior (%s): %s contra %s.',
                $d >= 0 ? 'creció' : 'bajó', ReportPdf::pct(abs($d)), self::shortRange($pf, $pt), ReportPdf::money($s['total']), ReportPdf::money($p['total']));
        }
        if (count($daily) > 1) {
            $best = array_reduce($daily, fn($c, $x) => $c === null || $x['total'] > $c['total'] ? $x : $c);
            $withSales = array_filter($daily, fn($x) => $x['total'] > 0);
            $ins[] = sprintf('Mejor día: %s con %s en %d órdenes. Se vendió en %d de %d días; promedio diario %s.',
                self::dayName($best['fecha']), ReportPdf::money($best['total']), $best['ordenes'], count($withSales), count($daily), ReportPdf::money($s['total'] / count($daily)));
        }
        if ($this->days() >= 14) {
            $wd = array_filter($this->weekdayStats($daily), fn($w) => $w['dias'] > 0);
            usort($wd, fn($a, $b) => $b['promedio'] <=> $a['promedio']);
            $top = reset($wd);
            $low = end($wd);
            if ($top && $low && $top !== $low) {
                $ins[] = sprintf('Los %s son el día más fuerte (promedio %s) y los %s el más débil (%s): buen día para promociones o para ajustar personal.',
                    mb_strtolower($top['dia']) . ($top['dia'] === 'Sábado' || $top['dia'] === 'Domingo' ? 's' : ''), ReportPdf::money($top['promedio']),
                    mb_strtolower($low['dia']) . ($low['dia'] === 'Sábado' || $low['dia'] === 'Domingo' ? 's' : ''), ReportPdf::money($low['promedio']));
            }
        }
        [$ph, $pshare] = self::peakWindow($hourly, $s['total']);
        $ins[] = sprintf('Horario pico: de %s a %s concentra el %s de la venta. Asegura personal y producto listo en esa franja.',
            self::hour($ph), self::hour($ph + 3), ReportPdf::pct($pshare));
        if ($products) {
            $tot = array_sum(array_column($allProducts, 'importe')) ?: 1;
            $top5 = array_sum(array_slice(array_column($allProducts, 'importe'), 0, 5));
            $ins[] = sprintf('Producto estrella: %s (%d uds). Los 5 productos con más importe generan el %s del total de productos.',
                $products[0]['nombre'], (int)$products[0]['unidades'], ReportPdf::pct($top5 / $tot * 100));
        }
        if ($methods) {
            $mt = array_sum(array_column($methods, 'total')) ?: 1;
            $cash = ($methods['efectivo']['total'] ?? 0) / $mt * 100;
            $ins[] = sprintf('El efectivo representa el %s de lo cobrado (%s); el resto entra por tarjeta o transferencia.',
                ReportPdf::pct($cash), ReportPdf::money($methods['efectivo']['total'] ?? 0));
        }
        $pdf->insights($ins);

        // Tendencia
        $trend = $this->trend($daily);
        if ($this->from === $this->to) {
            $this->hourlySection($pdf, $hourly);
        } else {
            $pdf->section($trend['title'], 'Venta neta cobrada en cada período. Úsala para detectar tendencias y días atípicos.', 60);
            $pdf->barChart($trend['labels'], [['name' => 'Venta', 'values' => $trend['values'], 'color' => ReportPdf::ACCENT]], ['height' => 58]);
        }

        // Comparativa
        $pdf->section('Comparativa contra el período anterior', 'Mismo número de días inmediatamente antes: ' . self::shortRange($pf, $pt) . '.', 50);
        $row = function (string $label, float $a, float $b, string $fmt, bool $invert = false) use ($pdf) {
            $f = fn($v) => match ($fmt) { 'money' => ReportPdf::money($v), 'min' => self::minutes($v), default => number_format($v) };
            [$txt, $color] = $pdf->deltaLabel(self::delta($a, $b), $invert);
            return [$label, $f($a), $f($b), ['text' => $txt, 'color' => $color, 'bold' => true]];
        };
        $pdf->table([['Indicador', 40], ['Período actual', 22, 'R'], ['Período anterior', 22, 'R'], ['Variación', 16, 'R']], [
            $row('Venta neta', $s['total'], $p['total'], 'money'),
            $row('Venta bruta', $s['subtotal'], $p['subtotal'], 'money'),
            $row('Descuentos', $s['descuento'], $p['descuento'], 'money', true),
            $row('Órdenes cobradas', $s['ordenes'], $p['ordenes'], 'n'),
            $row('Ticket promedio', $s['ticket'], $p['ticket'], 'money'),
            $row('Comensales registrados', $ops['personas'], $opsPrev['personas'], 'n'),
            $row('Venta por persona', $ops['por_persona'], $opsPrev['por_persona'], 'money'),
            $row('Mesas atendidas', $s['mesas'], $p['mesas'], 'n'),
            $row('Órdenes canceladas', $ops['canceladas'], $opsPrev['canceladas'], 'n', true),
        ]);

        // Día de la semana
        if ($this->days() >= 7) {
            $wd = $this->weekdayStats($daily);
            $pdf->section('Desempeño por día de la semana', 'Promedio por día (lunes a domingo) dentro del rango. Ayuda a planear turnos, compras y promociones.', 60);
            $pdf->barChart(self::DAYS_SHORT, [['name' => 'Promedio', 'values' => array_column($wd, 'promedio'), 'color' => ReportPdf::ACCENT]], ['height' => 46]);
            $maxAvg = max(array_column($wd, 'promedio')) ?: 1;
            $pdf->table([['Día', 18], ['Días en rango', 13, 'C'], ['Venta total', 18, 'R'], ['Promedio por día', 18, 'R'], ['Órdenes / día', 14, 'R'], ['Ticket', 14, 'R'], ['', 20]],
                array_map(fn($w) => [$w['dia'], (string)$w['dias'], ReportPdf::money($w['total']), ['text' => ReportPdf::money($w['promedio']), 'bold' => true], number_format($w['ordenes_prom'], 1), ReportPdf::money($w['ticket']), ['bar' => $w['promedio'] / $maxAvg, 'text' => '']], $wd));
        }

        if ($this->from !== $this->to) {
            $this->hourlySection($pdf, $hourly);
        }

        // Métodos de pago
        $pdf->section('Métodos de pago', 'Lo cobrado por cada método (incluye cuentas divididas). Útil para conciliar con la terminal y el banco.', 40);
        $mt = array_sum(array_column($methods, 'total')) ?: 1;
        $pdf->table([['Método', 22], ['Pagos', 10, 'R'], ['Total', 18, 'R'], ['Participación', 30], ['Promedio', 16, 'R'], ['Mayor', 16, 'R']],
            array_map(fn($m) => [$m['nombre'], (string)$m['ordenes'], ['text' => ReportPdf::money($m['total']), 'bold' => true], ['bar' => $m['total'] / $mt, 'text' => ReportPdf::pct($m['total'] / $mt * 100)], ReportPdf::money($m['promedio']), ReportPdf::money($m['maximo'])], array_values($methods)),
            ['total' => ['Total', (string)array_sum(array_column($methods, 'ordenes')), ReportPdf::money($mt), '100%', '', '']]);

        // Productos
        $pdf->section('Top 10 productos', 'Por unidades vendidas (netas de cancelaciones). Importe estimado a precio de lista.', 50);
        $maxU = max(array_map('floatval', array_column($products, 'unidades')) ?: [1]) ?: 1;
        $pdf->table([['#', 5, 'C'], ['Producto', 40], ['Unidades', 12, 'R'], ['Importe', 16, 'R'], ['', 22]],
            array_map(fn($x, $i) => [(string)($i + 1), $x['nombre'], ['text' => number_format($x['unidades']), 'bold' => true], ReportPdf::money($x['ingresos']), ['bar' => $x['unidades'] / $maxU, 'text' => '']], $products, array_keys($products)));

        // Mesas
        if ($tables) {
            $pdf->section('Venta por mesa', 'Mesas con más venta en el período (máximo 12).', 40);
            $maxT = max(array_map('floatval', array_column($tables, 'total'))) ?: 1;
            $tables = array_slice($tables, 0, 12);
            $pdf->table([['Mesa', 30], ['Órdenes', 12, 'R'], ['Venta', 18, 'R'], ['Ticket', 16, 'R'], ['', 24]],
                array_map(fn($t) => [$t['mesa'], (string)$t['ordenes'], ['text' => ReportPdf::money($t['total']), 'bold' => true], ReportPdf::money($t['ordenes'] ? $t['total'] / $t['ordenes'] : 0), ['bar' => $t['total'] / $maxT, 'text' => '']], $tables));
        }

        $pdf->note('Notas: la venta neta es lo cobrado después de descuentos. Las fechas se toman de la apertura de cada orden. Venta por persona considera solo órdenes con número de comensales registrado.');
    }

    private function hourlySection(ReportPdf $pdf, array $hourly): void
    {
        $hours = array_keys(array_filter($hourly, fn($h) => $h['ordenes'] > 0));
        $from = $hours ? max(0, min($hours) - 1) : 8;
        $to = $hours ? min(23, max($hours) + 1) : 22;
        $labels = [];
        $values = [];
        $orders = [];
        for ($h = $from; $h <= $to; $h++) {
            $labels[] = str_pad((string)$h, 2, '0', STR_PAD_LEFT) . 'h';
            $values[] = $hourly[$h]['total'];
            $orders[] = $hourly[$h]['ordenes'];
        }
        $pdf->section('Venta por hora', 'Hora de apertura de la orden. Identifica las horas pico para programar personal y preparación.', 62);
        $pdf->barChart($labels, [['name' => 'Venta', 'values' => $values, 'color' => ReportPdf::WARN]], ['height' => 48]);
    }

    // ── Productos y corte de caja ───────────────────────────

    private function productos(ReportPdf $pdf): void
    {
        $r = $this->r;
        $s = $r->summary($this->from, $this->to);
        $methods = $r->paymentMethods($this->from, $this->to);
        $all = $r->productPerformance($this->from, $this->to);
        $sold = array_values(array_filter($all, fn($x) => $x['unidades'] > 0));
        $unsold = array_values(array_filter($all, fn($x) => $x['unidades'] <= 0));
        $cancelled = array_values(array_filter($all, fn($x) => $x['cancelados'] > 0));
        usort($cancelled, fn($a, $b) => $b['cancelados'] <=> $a['cancelados']);
        $units = array_sum(array_column($sold, 'unidades'));
        $importe = array_sum(array_column($sold, 'importe'));

        $pdf->kpis([
            ['label' => 'Venta neta cobrada', 'value' => ReportPdf::money($s['total']), 'hint' => number_format($s['ordenes']) . ' órdenes'],
            ['label' => 'Unidades vendidas', 'value' => number_format($units), 'hint' => $s['ordenes'] ? number_format($units / $s['ordenes'], 1) . ' por orden' : '—', 'accent' => ReportPdf::WARN],
            ['label' => 'Productos con venta', 'value' => count($sold) . ' de ' . count($all), 'hint' => count($unsold) . ' sin venta en el período', 'accent' => ReportPdf::VIOLET],
            ['label' => 'Unidades canceladas', 'value' => number_format(array_sum(array_column($cancelled, 'cancelados'))), 'hint' => count($cancelled) . ' productos con cancelación', 'accent' => $cancelled ? ReportPdf::BAD : ReportPdf::GOOD],
        ]);

        // Corte de caja
        $pdf->section('Corte de caja', 'Total cobrado por método de pago en el período (incluye cuentas divididas).', 50);
        $mt = array_sum(array_column($methods, 'total'));
        $pdf->table([['Método de pago', 30], ['Pagos', 12, 'R'], ['Total', 20, 'R'], ['Participación', 30]],
            array_map(fn($m) => [$m['nombre'], (string)$m['ordenes'], ['text' => ReportPdf::money($m['total']), 'bold' => true], ['bar' => $mt > 0 ? $m['total'] / $mt : 0, 'text' => ReportPdf::pct($mt > 0 ? $m['total'] / $mt * 100 : 0)]], array_values($methods)),
            ['total' => ['Total cobrado', (string)array_sum(array_column($methods, 'ordenes')), ReportPdf::money($mt), ''], 'rowH' => 6.5]);
        $tarjeta = ($methods['debito']['total'] ?? 0) + ($methods['credito']['total'] ?? 0) + ($methods['tarjeta']['total'] ?? 0);
        $pdf->kpis([
            ['label' => 'Efectivo en caja (esperado)', 'value' => ReportPdf::money($methods['efectivo']['total'] ?? 0), 'hint' => 'Antes de gastos y propinas', 'accent' => ReportPdf::GOOD],
            ['label' => 'Tarjeta (débito + crédito)', 'value' => ReportPdf::money($tarjeta), 'hint' => 'Conciliar con la terminal'],
            ['label' => 'Transferencias', 'value' => ReportPdf::money($methods['transferencia']['total'] ?? 0), 'hint' => 'Conciliar con el banco', 'accent' => ReportPdf::VIOLET],
        ], 3);

        if (!$sold) {
            $this->emptyNotice($pdf);
            return;
        }

        // Hallazgos (ABC)
        $acc = 0;
        $abc = [];
        foreach ($sold as $x) {
            $acc += $x['importe'];
            $share = $importe > 0 ? $acc / $importe * 100 : 100;
            $abc[] = $x + ['acumulado' => $share, 'clase' => $share <= 80.0001 || !$abc ? 'A' : ($share <= 95.0001 ? 'B' : 'C')];
        }
        $countA = count(array_filter($abc, fn($x) => $x['clase'] === 'A'));
        $countC = count(array_filter($abc, fn($x) => $x['clase'] === 'C'));
        $byType = [];
        foreach ($sold as $x) {
            $byType[$x['tipo']] ??= ['tipo' => $x['tipo'], 'productos' => 0, 'unidades' => 0, 'importe' => 0.0];
            $byType[$x['tipo']]['productos']++;
            $byType[$x['tipo']]['unidades'] += $x['unidades'];
            $byType[$x['tipo']]['importe'] += $x['importe'];
        }
        usort($byType, fn($a, $b) => $b['importe'] <=> $a['importe']);

        $pdf->insights([
            sprintf('%d productos (clase A, %s del catálogo vendido) generan el 80%% del importe: cuida su disponibilidad, calidad y precio.', $countA, ReportPdf::pct($countA / count($sold) * 100, 0)),
            $countC ? sprintf('%d productos (clase C) aportan solo el último 5%% del importe: candidatos a revisar receta, precio o permanencia en el menú.', $countC) : '',
            $unsold ? sprintf('%d productos del catálogo no se vendieron en el período (lista al final).', count($unsold)) : 'Todos los productos del catálogo tuvieron al menos una venta.',
            $byType ? sprintf('La categoría con más importe es %s (%s, %s del total).', $byType[0]['tipo'], ReportPdf::money($byType[0]['importe']), ReportPdf::pct($importe > 0 ? $byType[0]['importe'] / $importe * 100 : 0)) : '',
            $cancelled ? sprintf('El producto con más cancelaciones es %s (%d uds): revisar si es error de captura o de cocina.', $cancelled[0]['nombre'], $cancelled[0]['cancelados']) : '',
        ]);

        // Por categoría
        $pdf->section('Venta por categoría', 'Importe a precio de lista agrupado por tipo de producto.', 40);
        $pdf->table([['Categoría', 26], ['Productos', 12, 'R'], ['Unidades', 12, 'R'], ['Importe', 18, 'R'], ['Participación', 32]],
            array_map(fn($t) => [$t['tipo'], (string)$t['productos'], number_format($t['unidades']), ['text' => ReportPdf::money($t['importe']), 'bold' => true], ['bar' => $importe > 0 ? $t['importe'] / $importe : 0, 'text' => ReportPdf::pct($importe > 0 ? $t['importe'] / $importe * 100 : 0)]], $byType),
            ['total' => ['Total', (string)count($sold), number_format($units), ReportPdf::money($importe), '100%']]);

        // ABC
        $pdf->section('Análisis ABC de productos (Pareto)', 'A = productos que suman el 80% del importe · B = siguiente 15% · C = último 5%. Ordenado por importe.', 50);
        $colors = ['A' => ReportPdf::GOOD, 'B' => ReportPdf::WARN, 'C' => ReportPdf::BAD];
        $pdf->table([['#', 5, 'C'], ['Producto', 36], ['Categoría', 18], ['Precio', 11, 'R'], ['Uds', 8, 'R'], ['Órdenes', 9, 'R'], ['Importe', 14, 'R'], ['% Acum.', 10, 'R'], ['Clase', 7, 'C']],
            array_map(fn($x, $i) => [(string)($i + 1), $x['nombre'], $x['tipo'], ReportPdf::money($x['precio']), number_format($x['unidades']), (string)$x['ordenes'], ['text' => ReportPdf::money($x['importe']), 'bold' => true], ReportPdf::pct($x['acumulado']), ['text' => $x['clase'], 'bold' => true, 'color' => $colors[$x['clase']]]], $abc, array_keys($abc)),
            ['font' => 7.6, 'rowH' => 5.6, 'total' => ['', 'Total', '', '', number_format($units), '', ReportPdf::money($importe), '', '']]);

        if ($cancelled) {
            $pdf->section('Cancelaciones por producto', 'Unidades canceladas en órdenes cobradas del período.', 30);
            $pdf->table([['Producto', 40], ['Categoría', 22], ['Canceladas', 14, 'R'], ['Vendidas', 14, 'R'], ['% cancelado', 14, 'R']],
                array_map(fn($x) => [$x['nombre'], $x['tipo'], ['text' => (string)$x['cancelados'], 'bold' => true, 'color' => ReportPdf::BAD], number_format($x['unidades']), ReportPdf::pct($x['cancelados'] / max(1, $x['cancelados'] + $x['unidades']) * 100)], $cancelled));
        }

        if ($unsold) {
            $pdf->section('Productos sin venta', 'Productos del catálogo que no se vendieron en el período. Considera promoverlos, ajustarlos o retirarlos.', 30);
            $pairs = array_chunk($unsold, 2);
            $pdf->table([['Producto', 30], ['Categoría', 18], ['Precio', 12, 'R'], ['Producto', 30], ['Categoría', 18], ['Precio', 12, 'R']],
                array_map(function ($pair) {
                    [$a, $b] = $pair + [null, null];
                    return [$a['nombre'], $a['tipo'], ReportPdf::money($a['precio']), $b['nombre'] ?? '', $b['tipo'] ?? '', $b ? ReportPdf::money($b['precio']) : ''];
                }, $pairs), ['font' => 7.4, 'rowH' => 5.4]);
        }

        $pdf->note('El importe por producto se calcula con el precio de lista actual × unidades netas; puede diferir de la venta neta por descuentos, variedades o cambios de precio.');
    }

    // ── Órdenes del período ─────────────────────────────────

    private function ordenes(ReportPdf $pdf): void
    {
        $r = $this->r;
        $s = $r->summary($this->from, $this->to);
        $ops = $r->operations($this->from, $this->to);
        $orders = $r->ordersDetail($this->from, $this->to);
        $staff = $r->staffSales($this->from, $this->to);
        $methods = array_filter($r->paymentMethods($this->from, $this->to), fn($m) => $m['ordenes'] > 0);

        $pdf->kpis([
            ['label' => 'Órdenes cobradas', 'value' => number_format($s['ordenes']), 'hint' => $ops['canceladas'] . ' canceladas'],
            ['label' => 'Venta neta', 'value' => ReportPdf::money($s['total']), 'hint' => 'Descuentos: ' . ReportPdf::money($s['descuento']), 'accent' => ReportPdf::GOOD],
            ['label' => 'Ticket promedio', 'value' => ReportPdf::money($s['ticket']), 'accent' => ReportPdf::VIOLET, 'hint' => 'Por orden'],
            ['label' => 'Comensales', 'value' => number_format($ops['personas']), 'hint' => $ops['personas'] ? ReportPdf::money($ops['por_persona']) . ' por persona' : 'Sin registrar', 'accent' => ReportPdf::WARN],
            ['label' => 'Tiempo promedio de mesa', 'value' => self::minutes($ops['minutos_mesa']), 'hint' => 'De abrir a cobrar', 'accent' => ReportPdf::MUTED],
        ], 5);

        if (!$orders) {
            $this->emptyNotice($pdf);
            return;
        }

        // Hallazgos
        $longest = array_reduce($orders, fn($c, $o) => $o['minutos'] !== null && ($c === null || $o['minutos'] > $c['minutos']) ? $o : $c);
        $biggest = array_reduce($orders, fn($c, $o) => $c === null || $o['total'] > $c['total'] ? $o : $c);
        $pdf->insights([
            $biggest ? sprintf('Orden más alta: %s en %s por %s.', $biggest['codigo'], $biggest['mesa'] ?? '—', ReportPdf::money($biggest['total'])) : '',
            $longest ? sprintf('Mesa con más tiempo abierta: %s (%s). Tiempos muy largos pueden indicar cuentas que se cobraron tarde en el sistema.', $longest['mesa'] ?? '—', self::minutes((float)$longest['minutos'])) : '',
            count($staff) > 1 ? sprintf('%s atendió más venta (%s en %d órdenes).', $staff[0]['mesero'], ReportPdf::money($staff[0]['total']), $staff[0]['ordenes']) : '',
        ], 'Observaciones');

        // Por mesero y por método, lado a lado
        $w = $pdf->contentWidth();
        $half = ($w - 6) / 2;
        $pdf->section('Resumen por mesero y por método de pago', 'Mesero = usuario que abrió la orden.', 40);
        $y = $pdf->GetY();
        $pageStart = $pdf->PageNo();
        $pdf->table([['Mesero', 30], ['Órdenes', 12, 'R'], ['Comensales', 14, 'R'], ['Venta', 18, 'R'], ['Ticket', 16, 'R']],
            array_map(fn($x) => [$x['mesero'], (string)$x['ordenes'], (string)$x['personas'], ['text' => ReportPdf::money($x['total']), 'bold' => true], ReportPdf::money($x['ticket'])], $staff),
            ['width' => $half]);
        $yAfterLeft = $pdf->GetY();
        if ($pdf->PageNo() === $pageStart) {
            $pdf->SetY($y);
        }
        $mt = array_sum(array_column($methods, 'total')) ?: 1;
        $pdf->table([['Método', 22], ['Pagos', 10, 'R'], ['Total', 18, 'R'], ['%', 10, 'R']],
            array_map(fn($m) => [$m['nombre'], (string)$m['ordenes'], ['text' => ReportPdf::money($m['total']), 'bold' => true], ReportPdf::pct($m['total'] / $mt * 100)], array_values($methods)),
            ['x' => $pdf->left() + $half + 6, 'width' => $half, 'total' => ['Total', (string)array_sum(array_column($methods, 'ordenes')), ReportPdf::money($mt), '100%']]);
        $pdf->SetY(max($pdf->GetY(), $yAfterLeft));

        // Detalle
        $pdf->section('Detalle de órdenes', 'Ordenadas por hora de apertura. Desc. = descuento por promociones o porcentaje.', 26);
        $labels = SalesReport::PAYMENT_LABELS;
        $multiDay = $this->from !== $this->to;
        $rows = [];
        $tot = ['sub' => 0, 'desc' => 0, 'total' => 0, 'pers' => 0, 'pz' => 0];
        foreach ($orders as $i => $o) {
            $desc = max(0, (float)$o['subtotal'] - (float)$o['total']);
            $tot['sub'] += $o['subtotal'];
            $tot['desc'] += $desc;
            $tot['total'] += $o['total'];
            $tot['pers'] += max(0, (int)$o['numero_personas']);
            $tot['pz'] += (int)$o['piezas'];
            $metodo = $o['pagos_parciales'] > 0 ? 'Dividida (' . $o['pagos_parciales'] . ')' : ($labels[strtolower((string)$o['metodo_pago'])] ?? ucfirst((string)$o['metodo_pago']));
            $rows[] = [
                (string)($i + 1),
                $o['codigo'],
                $o['mesa'] ?? '—',
                $o['mesero'],
                date($multiDay ? 'd/m H:i' : 'H:i', strtotime($o['creada_en'])),
                $o['cerrada_en'] ? date('H:i', strtotime($o['cerrada_en'])) : '—',
                $o['minutos'] !== null ? self::minutes((float)$o['minutos']) : '—',
                $o['numero_personas'] > 0 ? (string)$o['numero_personas'] : '—',
                (string)$o['piezas'],
                $metodo,
                ReportPdf::money($o['subtotal']),
                $desc > 0 ? ['text' => '-' . ReportPdf::money($desc), 'color' => ReportPdf::BAD] : '—',
                ['text' => ReportPdf::money($o['total']), 'bold' => true],
            ];
        }
        $pdf->table([['#', 5, 'C'], ['Código', 30], ['Mesa', 22], ['Mesero', 22], ['Apertura', $multiDay ? 13 : 10, 'C'], ['Cierre', 9, 'C'], ['Duración', 13, 'R'], ['Pers.', 7, 'C'], ['Pzas', 7, 'C'], ['Método', 17], ['Subtotal', 14, 'R'], ['Desc.', 12, 'R'], ['Total', 14, 'R']],
            $rows, ['font' => 7.6, 'rowH' => 5.6, 'total' => ['', count($orders) . ' órdenes', '', '', '', '', '', (string)$tot['pers'], (string)$tot['pz'], '', ReportPdf::money($tot['sub']), $tot['desc'] > 0 ? '-' . ReportPdf::money($tot['desc']) : '—', ReportPdf::money($tot['total'])]]);

    }

    // ── Promociones y descuentos ────────────────────────────

    private function promociones(ReportPdf $pdf): void
    {
        $r = $this->r;
        [$pf, $pt] = $r->previousRange($this->from, $this->to);
        $s = $r->summary($this->from, $this->to);
        $p = $r->summary($pf, $pt);
        $d = $r->discountBreakdown($this->from, $this->to);
        $promos = $r->appliedPromotions($this->from, $this->to);
        $unused = $r->unusedPromotions($this->from, $this->to);
        $discountPct = $s['subtotal'] > 0 ? $s['descuento'] / $s['subtotal'] * 100 : 0;
        $withPct = $d['ordenes'] > 0 ? $d['con_descuento'] / $d['ordenes'] * 100 : 0;

        $pdf->kpis([
            ['label' => 'Descuentos otorgados', 'value' => ReportPdf::money($s['descuento']), 'delta' => self::delta($s['descuento'], $p['descuento']), 'invert' => true, 'hint' => 'vs ' . self::shortRange($pf, $pt), 'accent' => ReportPdf::BAD],
            ['label' => '% de la venta bruta', 'value' => ReportPdf::pct($discountPct), 'hint' => 'Bruta: ' . ReportPdf::money($s['subtotal']), 'accent' => ReportPdf::WARN],
            ['label' => 'Órdenes con descuento', 'value' => number_format($d['con_descuento']) . ' de ' . number_format($d['ordenes']), 'hint' => ReportPdf::pct($withPct) . ' de las órdenes', 'accent' => ReportPdf::VIOLET],
            ['label' => 'Ticket con / sin descuento', 'value' => ReportPdf::money($d['ticket_con'], 0) . ' / ' . ReportPdf::money($d['ticket_sin'], 0), 'hint' => 'Promedio por orden', 'accent' => ReportPdf::GOOD],
        ]);

        $ins = [];
        if ($d['con_descuento'] > 0 && $d['ticket_sin'] > 0) {
            $diff = self::delta($d['ticket_con'], $d['ticket_sin']);
            $ins[] = sprintf('Las órdenes con descuento tienen un ticket promedio %s %s que las órdenes sin descuento (%s vs %s).',
                ReportPdf::pct(abs((float)$diff)), $diff >= 0 ? 'mayor' : 'menor', ReportPdf::money($d['ticket_con']), ReportPdf::money($d['ticket_sin']));
        }
        if ($s['descuento'] > 0) {
            $ventaCon = $d['ticket_con'] * $d['con_descuento'];
            $ins[] = sprintf('Por cada $1 de descuento se cobraron %s en esas mismas órdenes.', ReportPdf::money($ventaCon / $s['descuento']));
        } else {
            $ins[] = 'No se otorgaron descuentos en el período.';
        }
        if ($promos) {
            $ins[] = sprintf('La promoción con más impacto fue "%s": %s de descuento en %d %s.', $promos[0]['nombre'], ReportPdf::money($promos[0]['descuento']), $promos[0]['ordenes'], $promos[0]['ordenes'] == 1 ? 'orden' : 'órdenes');
        }
        if ($d['manual_ordenes'] > 0) {
            $ins[] = sprintf('Se aplicó descuento manual (%%) en %d órdenes por aproximadamente %s: verificar que estén autorizados.', $d['manual_ordenes'], ReportPdf::money($d['manual_monto']));
        }
        if ($unused) {
            $ins[] = sprintf('%d promociones activas no se usaron en el período: revisar su vigencia, horario o difusión.', count($unused));
        }
        $pdf->insights($ins);

        // Desglose (promociones + manual + otros = descuento total)
        $ds = $r->discountSummary($this->from, $this->to);
        $promoTotal = $ds['promo_monto'];
        $share = fn(float $v): array => ['bar' => $ds['total'] > 0 ? $v / $ds['total'] : 0, 'text' => ReportPdf::pct($ds['total'] > 0 ? $v / $ds['total'] * 100 : 0)];
        $pdf->section('Origen de los descuentos', 'De dónde provienen los descuentos del período. Una orden puede tener promoción y descuento manual.', 40);
        $pdf->table([['Concepto', 40], ['Órdenes', 14, 'R'], ['Monto', 18, 'R'], ['% del descuento', 28]], array_values(array_filter([
            ['Promociones automáticas', (string)$ds['promo_ordenes'], ['text' => ReportPdf::money($ds['promo_monto']), 'bold' => true], $share($ds['promo_monto'])],
            ['Descuento manual (%)', (string)$ds['manual_ordenes'], ['text' => ReportPdf::money($ds['manual_monto']), 'bold' => true], $share($ds['manual_monto'])],
            $ds['otros_monto'] > 0 ? ['Otros ajustes (personal, cuentas divididas)', (string)$ds['otros_ordenes'], ['text' => ReportPdf::money($ds['otros_monto']), 'bold' => true], $share($ds['otros_monto'])] : null,
        ])), ['total' => ['Total descuentos', (string)(int)$d['con_descuento'], ReportPdf::money($ds['total']), '']]);
        if ($d['personal_ordenes'] > 0) {
            $pdf->note(sprintf('Consumo de personal: %d órdenes por %s (incluidas en la venta).', $d['personal_ordenes'], ReportPdf::money($d['personal_total'])));
        }

        // Promociones aplicadas
        $pdf->section('Promociones aplicadas', 'Uso y costo de cada promoción en órdenes cobradas.', 40);
        $types = ['2x1' => '2x1', 'descuento_personal' => 'Desc. personal', 'porcentaje' => 'Porcentaje', 'monto_fijo' => 'Monto fijo'];
        $pdf->table([['Promoción', 32], ['Tipo', 14], ['Órdenes', 11, 'R'], ['Descuento', 16, 'R'], ['Prom./orden', 16, 'R'], ['% del total', 26]],
            array_map(fn($x) => [$x['nombre'], $types[$x['tipo']] ?? ucfirst(str_replace('_', ' ', $x['tipo'])), (string)$x['ordenes'], ['text' => ReportPdf::money($x['descuento']), 'bold' => true], ReportPdf::money($x['ordenes'] ? $x['descuento'] / $x['ordenes'] : 0), ['bar' => $promoTotal > 0 ? $x['descuento'] / $promoTotal : 0, 'text' => ReportPdf::pct($promoTotal > 0 ? $x['descuento'] / $promoTotal * 100 : 0)]], $promos),
            ['empty' => 'No se aplicaron promociones en el período', 'total' => $promos ? ['Total', (string)$ds['promo_ordenes'], '', ReportPdf::money($promoTotal), '', ''] : null]);

        $promoOrders = $r->promotionOrders($this->from, $this->to);
        if ($promoOrders) {
            $pdf->section('Órdenes con promoción', 'Cada orden cobrada con al menos una promoción.', 40);
            $pdf->table([['Orden', 20], ['Cuándo', 11], ['Mesa', 11], ['Mesero', 15], ['Promociones', 19], ['Subtotal', 12, 'R'], ['Descuento', 12, 'R']],
                array_map(fn($o) => ['#' . $o['codigo'], date('d/m H:i', strtotime($o['creada_en'])), (string)($o['mesa'] ?? '—'), (string)($o['mesero'] ?? '—'), (string)$o['promociones'], ReportPdf::money($o['subtotal']), ['text' => '-' . ReportPdf::money($o['descuento']), 'bold' => true]], $promoOrders),
                ['total' => ['Total', '', '', '', '', '', '-' . ReportPdf::money($promoTotal)]]);
        }

        // Descuentos manuales
        $pdf->section('Descuentos manuales', 'Descuentos en porcentaje activados a mano en la mesa, por porcentaje y por orden.', 40);
        $byPct = $r->manualDiscountsByPercent($this->from, $this->to);
        $pdf->table([['Porcentaje', 40], ['Órdenes', 20, 'R'], ['Descuento', 40, 'R']],
            array_map(fn($g) => [\POS\Reports\SalesReport::percentLabel($g['porcentaje']), (string)$g['ordenes'], ['text' => ReportPdf::money($g['descuento']), 'bold' => true]], $byPct),
            ['empty' => 'No se aplicaron descuentos manuales en el período', 'total' => $byPct ? ['Total', (string)$ds['manual_ordenes'], ReportPdf::money($ds['manual_monto'])] : null]);
        $manual = $r->manualDiscountOrders($this->from, $this->to);
        if ($manual) {
            $pdf->table([['Orden', 20], ['Cuándo', 11], ['Mesa', 11], ['Mesero', 14], ['Aplicó', 14], ['%', 6, 'R'], ['Subtotal', 12, 'R'], ['Descuento', 12, 'R']],
                array_map(fn($o) => ['#' . $o['codigo'], date('d/m H:i', strtotime($o['creada_en'])), (string)($o['mesa'] ?? '—'), (string)($o['mesero'] ?? '—'), (string)($o['aplico'] ?? 'Sin registro'), \POS\Reports\SalesReport::percentLabel($o['porcentaje']), ReportPdf::money($o['subtotal']), ['text' => '-' . ReportPdf::money($o['descuento']), 'bold' => true]], $manual),
                ['total' => ['Total', '', '', '', '', '', '', '-' . ReportPdf::money($ds['manual_monto'])]]);
        }

        // Descuento por día
        if ($this->from !== $this->to && $s['descuento'] > 0) {
            $daily = $r->dailyDiscounts($this->from, $this->to);
            if (count($daily) <= 45) {
                $pdf->section('Descuento por día', 'Monto descontado cada día del período.', 50);
                $pdf->barChart(array_map(fn($x) => date('d/m', strtotime($x['fecha'])), $daily), [['name' => 'Descuento', 'values' => array_column($daily, 'descuento'), 'color' => ReportPdf::BAD]], ['height' => 44]);
            }
        }

        if ($unused) {
            $pdf->section('Promociones activas sin uso', 'Activas en el sistema, pero sin aplicaciones en el período.', 30);
            $pdf->table([['Promoción', 50], ['Tipo', 20], ['Valor', 14, 'R']],
                array_map(fn($x) => [$x['nombre'], $types[$x['tipo']] ?? ucfirst(str_replace('_', ' ', $x['tipo'])), (string)(float)$x['valor']], $unused));
        }

        $pdf->note('Descuento = venta bruta (precio de lista) − venta neta cobrada. El descuento manual se estima con el porcentaje registrado en cada orden.');
    }
}
