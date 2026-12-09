<?php
/**
 * ReportPdf — Plantilla común de los reportes PDF.
 *
 * Encabezado con logo, título y período; pie con datos del negocio, quién generó
 * el reporte y "Página X de Y". Incluye componentes reutilizables: tarjetas de
 * indicadores (KPI), hallazgos, tablas con encabezado repetido al cambiar de
 * página, gráficas de barras verticales y barras horizontales de participación.
 *
 * Todo el texto se recibe en UTF-8 y se convierte a Windows-1252 (las fuentes
 * base de FPDF no soportan UTF-8). Usa siempre los métodos de esta clase para
 * escribir texto: no llames a Cell()/MultiCell() con texto UTF-8 directamente.
 */

namespace POS\Reports\Pdf;

require_once dirname(__DIR__, 3) . '/fpdf/fpdf.php';

class ReportPdf extends \FPDF
{
    // Paleta (gris profesional + acento de la app)
    public const INK     = [31, 41, 55];
    public const BODY    = [55, 65, 81];
    public const MUTED   = [107, 114, 128];
    public const LINE    = [229, 231, 235];
    public const SOFT    = [243, 244, 246];
    public const ZEBRA   = [249, 250, 251];
    public const ACCENT  = [61, 105, 117];
    public const ACCENT2 = [148, 178, 186];
    public const GOOD    = [5, 150, 105];
    public const BAD     = [225, 29, 72];
    public const WARN    = [217, 119, 6];
    public const VIOLET  = [124, 58, 237];
    public const SERIES  = [[61, 105, 117], [217, 119, 6], [124, 58, 237], [5, 150, 105], [225, 29, 72], [107, 114, 128]];

    protected string $reportTitle;
    protected string $reportSubtitle;
    protected string $periodLabel;
    protected array $company;
    protected string $generatedBy;
    protected ?string $logo;

    public function __construct(string $title, string $period, array $options = [])
    {
        parent::__construct($options['orientation'] ?? 'P', 'mm', 'A4');
        $this->reportTitle = $title;
        $this->reportSubtitle = $options['subtitle'] ?? '';
        $this->periodLabel = $period;
        $this->company = $options['company'] ?? [];
        $this->generatedBy = $options['generatedBy'] ?? '';
        $logo = $options['logo'] ?? null;
        $this->logo = $logo && is_file($logo) ? $logo : null;

        $this->SetMargins(14, 14, 14);
        $this->SetAutoPageBreak(true, 18);
        $this->AliasNbPages();
        $this->SetTitle($title . ' · ' . $period, true);
        $this->SetAuthor($this->company['nombre'] ?? 'Kalli Jaguar POS', true);
        $this->SetCreator('Kalli Jaguar POS', true);
        $this->SetDisplayMode('fullwidth');
    }

    // ── Utilidades ──────────────────────────────────────────

    /** UTF-8 → Windows-1252 */
    public static function tx(?string $s): string
    {
        $s = (string)$s;
        $out = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $s);
        return $out === false ? mb_convert_encoding($s, 'ISO-8859-1', 'UTF-8') : $out;
    }

    public static function money(float $v, int $decimals = 2): string
    {
        return ($v < 0 ? '-$' : '$') . number_format(abs($v), $decimals);
    }

    public static function pct(?float $v, int $decimals = 1): string
    {
        return $v === null ? '—' : number_format($v, $decimals) . '%';
    }

    public function contentWidth(): float
    {
        return $this->GetPageWidth() - $this->lMargin - $this->rMargin;
    }

    public function left(): float
    {
        return $this->lMargin;
    }

    protected function color(array $rgb, string $what = 'text'): void
    {
        match ($what) {
            'fill' => $this->SetFillColor(...$rgb),
            'draw' => $this->SetDrawColor(...$rgb),
            default => $this->SetTextColor(...$rgb),
        };
    }

    /** Escribe texto UTF-8 en una celda */
    public function cellText(float $w, float $h, string $txt, string $align = 'L', bool $fill = false, $border = 0, int $ln = 0): void
    {
        $this->Cell($w, $h, self::tx($txt), $border, $ln, $align, $fill);
    }

    /** Recorta un texto UTF-8 para que quepa en $w mm con la fuente actual */
    public function fit(string $txt, float $w): string
    {
        $raw = self::tx($txt);
        if ($this->GetStringWidth($raw) <= $w - 1.5) {
            return $txt;
        }
        $chars = mb_str_split($txt);
        while ($chars && $this->GetStringWidth(self::tx(implode('', $chars) . '…')) > $w - 1.5) {
            array_pop($chars);
        }
        return implode('', $chars) . '…';
    }

    /** Agrega página si no caben $h mm */
    public function ensureSpace(float $h): void
    {
        if ($this->GetY() + $h > $this->PageBreakTrigger) {
            $this->AddPage($this->CurOrientation);
        }
    }

    public function roundedRect(float $x, float $y, float $w, float $h, float $r, string $style = ''): void
    {
        $k = $this->k;
        $hp = $this->h;
        $op = $style === 'F' ? 'f' : ($style === 'FD' || $style === 'DF' ? 'B' : 'S');
        $arc = 4 / 3 * (M_SQRT2 - 1);
        $this->_out(sprintf('%.2F %.2F m', ($x + $r) * $k, ($hp - $y) * $k));
        $xc = $x + $w - $r; $yc = $y + $r;
        $this->_out(sprintf('%.2F %.2F l', $xc * $k, ($hp - $y) * $k));
        $this->arc($xc + $r * $arc, $yc - $r, $xc + $r, $yc - $r * $arc, $xc + $r, $yc);
        $xc = $x + $w - $r; $yc = $y + $h - $r;
        $this->_out(sprintf('%.2F %.2F l', ($x + $w) * $k, ($hp - $yc) * $k));
        $this->arc($xc + $r, $yc + $r * $arc, $xc + $r * $arc, $yc + $r, $xc, $yc + $r);
        $xc = $x + $r; $yc = $y + $h - $r;
        $this->_out(sprintf('%.2F %.2F l', $xc * $k, ($hp - ($y + $h)) * $k));
        $this->arc($xc - $r * $arc, $yc + $r, $xc - $r, $yc + $r * $arc, $xc - $r, $yc);
        $xc = $x + $r; $yc = $y + $r;
        $this->_out(sprintf('%.2F %.2F l', $x * $k, ($hp - $yc) * $k));
        $this->arc($xc - $r, $yc - $r * $arc, $xc - $r * $arc, $yc - $r, $xc, $yc - $r);
        $this->_out($op);
    }

    private function arc(float $x1, float $y1, float $x2, float $y2, float $x3, float $y3): void
    {
        $h = $this->h;
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c', $x1 * $this->k, ($h - $y1) * $this->k,
            $x2 * $this->k, ($h - $y2) * $this->k, $x3 * $this->k, ($h - $y3) * $this->k));
    }

    // ── Encabezado y pie ────────────────────────────────────

    public function Header(): void
    {
        $x = $this->lMargin;
        $w = $this->contentWidth();
        $first = $this->PageNo() === 1;

        if ($first) {
            // Banda superior
            $this->color(self::ACCENT, 'fill');
            $this->Rect(0, 0, $this->GetPageWidth(), 3, 'F');

            $top = 10;
            if ($this->logo) {
                $this->Image($this->logo, $x, $top, 0, 13);
            }
            $this->SetXY($x, $top);
            $this->SetFont('Helvetica', 'B', 8);
            $this->color(self::MUTED);
            $this->cellText($w, 4, mb_strtoupper($this->company['nombre'] ?? ''), 'R', false, 0, 2);
            $this->SetFont('Helvetica', '', 7.5);
            foreach (array_filter([$this->company['direccion'] ?? '', implode('  ·  ', array_filter([$this->company['telefono'] ?? '', $this->company['email'] ?? '', !empty($this->company['rfc']) ? 'RFC ' . $this->company['rfc'] : '']))]) as $line) {
                $this->cellText($w, 3.6, $this->fit($line, $w * 0.6), 'R', false, 0, 2);
            }

            $this->SetY(28);
            $this->SetFont('Helvetica', 'B', 18);
            $this->color(self::INK);
            $this->cellText($w, 8, $this->reportTitle, 'L', false, 0, 1);
            $this->SetFont('Helvetica', '', 9.5);
            $this->color(self::MUTED);
            $sub = trim($this->periodLabel . ($this->reportSubtitle ? '   ·   ' . $this->reportSubtitle : ''));
            $this->cellText($w, 5, $sub, 'L', false, 0, 1);
            $this->Ln(2);
            $this->color(self::LINE, 'draw');
            $this->SetLineWidth(0.3);
            $this->Line($x, $this->GetY(), $x + $w, $this->GetY());
            $this->Ln(5);
            return;
        }

        // Encabezado compacto en páginas siguientes
        $this->SetY(8);
        $this->SetFont('Helvetica', 'B', 9);
        $this->color(self::INK);
        $this->cellText($w / 2, 5, $this->reportTitle);
        $this->SetFont('Helvetica', '', 8);
        $this->color(self::MUTED);
        $this->cellText($w / 2, 5, $this->periodLabel, 'R', false, 0, 1);
        $this->color(self::LINE, 'draw');
        $this->SetLineWidth(0.3);
        $this->Line($x, 14.5, $x + $w, 14.5);
        $this->SetY(19);
    }

    public function Footer(): void
    {
        $x = $this->lMargin;
        $w = $this->contentWidth();
        $y = $this->GetPageHeight() - 12;
        $this->color(self::LINE, 'draw');
        $this->SetLineWidth(0.2);
        $this->Line($x, $y, $x + $w, $y);
        $this->SetXY($x, $y + 1.5);
        $this->SetFont('Helvetica', '', 7);
        $this->color(self::MUTED);
        $gen = 'Generado el ' . date('d/m/Y H:i') . ($this->generatedBy ? ' por ' . $this->generatedBy : '');
        $this->cellText($w * 0.7, 4, $gen . '  ·  Kalli Jaguar POS');
        $this->Cell($w * 0.3, 4, self::tx('Página ') . $this->PageNo() . ' de {nb}', 0, 0, 'R');
    }

    // ── Componentes ─────────────────────────────────────────

    /** Título de sección con descripción opcional */
    public function section(string $title, string $description = '', float $needs = 40): void
    {
        $this->ensureSpace($needs + 16);
        $this->Ln(1);
        $x = $this->lMargin;
        $y = $this->GetY();
        $this->color(self::ACCENT, 'fill');
        $this->Rect($x, $y + 0.8, 1.2, 4.4, 'F');
        $this->SetX($x + 3.5);
        $this->SetFont('Helvetica', 'B', 11.5);
        $this->color(self::INK);
        $this->cellText($this->contentWidth() - 3.5, 6, $title, 'L', false, 0, 1);
        if ($description !== '') {
            $this->SetX($x + 3.5);
            $this->SetFont('Helvetica', '', 8);
            $this->color(self::MUTED);
            $this->MultiCell($this->contentWidth() - 3.5, 3.8, self::tx($description));
        }
        $this->Ln(2.5);
    }

    /**
     * Fila de indicadores.
     * $items: [['label' => , 'value' => , 'delta' => ?float (%), 'hint' => ?, 'invert' => bool, 'accent' => rgb]]
     */
    public function kpis(array $items, int $perRow = 4): void
    {
        $gap = 3;
        $w = $this->contentWidth();
        $cw = ($w - $gap * ($perRow - 1)) / $perRow;
        $h = 21;
        foreach (array_chunk($items, $perRow) as $row) {
            $this->ensureSpace($h + 3);
            $y = $this->GetY();
            foreach ($row as $i => $it) {
                $x = $this->lMargin + $i * ($cw + $gap);
                $this->color(self::ZEBRA, 'fill');
                $this->color(self::LINE, 'draw');
                $this->SetLineWidth(0.25);
                $this->roundedRect($x, $y, $cw, $h, 1.6, 'DF');
                $this->color($it['accent'] ?? self::ACCENT, 'fill');
                $this->Rect($x, $y + 3, 0.9, $h - 6, 'F');

                $this->SetXY($x + 3.5, $y + 2.6);
                $this->SetFont('Helvetica', 'B', 6.8);
                $this->color(self::MUTED);
                $this->cellText($cw - 5, 3.5, $this->fit(mb_strtoupper($it['label']), $cw - 5));

                $this->SetXY($x + 3.5, $y + 7);
                $this->SetFont('Helvetica', 'B', $cw < 45 ? 12.5 : 14);
                $this->color(self::INK);
                $this->cellText($cw - 5, 6.5, $this->fit((string)$it['value'], $cw - 5));

                $this->SetXY($x + 3.5, $y + 14.6);
                $this->SetFont('Helvetica', '', 7);
                if (array_key_exists('delta', $it)) {
                    [$label, $color] = $this->deltaLabel($it['delta'], $it['invert'] ?? false);
                    $this->color($color);
                    $this->SetFont('Helvetica', 'B', 7);
                    $dw = $this->GetStringWidth(self::tx($label)) + 1.5;
                    $this->cellText($dw, 3.5, $label);
                    $this->SetFont('Helvetica', '', 7);
                    $this->color(self::MUTED);
                    $this->cellText($cw - 5 - $dw, 3.5, $this->fit($it['hint'] ?? 'vs período anterior', $cw - 5 - $dw));
                } elseif (!empty($it['hint'])) {
                    $this->color(self::MUTED);
                    $this->cellText($cw - 5, 3.5, $this->fit($it['hint'], $cw - 5));
                }
            }
            $this->SetY($y + $h + $gap);
        }
        $this->Ln(1);
    }

    /** [texto, color] de una variación porcentual */
    public function deltaLabel(?float $pct, bool $invert = false): array
    {
        if ($pct === null) {
            return ['Nuevo', self::MUTED];
        }
        if (abs($pct) < 0.05) {
            return ['= 0.0%', self::MUTED];
        }
        $good = $invert ? $pct < 0 : $pct > 0;
        return [($pct > 0 ? '+' : '-') . number_format(abs($pct), 1) . '%', $good ? self::GOOD : self::BAD];
    }

    /** Recuadro de hallazgos (lista de frases) */
    public function insights(array $lines, string $title = 'Hallazgos clave'): void
    {
        $lines = array_values(array_filter($lines));
        if (!$lines) {
            return;
        }
        $w = $this->contentWidth();
        $this->SetFont('Helvetica', '', 8.5);
        $lineH = 4.4;
        $rows = 0;
        foreach ($lines as $l) {
            $rows += max(1, (int)ceil($this->GetStringWidth(self::tx($l)) / ($w - 14)));
        }
        $h = 9 + $rows * $lineH + 2.5;
        $this->ensureSpace($h + 2);
        $x = $this->lMargin;
        $y = $this->GetY();
        $this->SetFillColor(236, 244, 246);
        $this->SetDrawColor(196, 216, 221);
        $this->SetLineWidth(0.25);
        $this->roundedRect($x, $y, $w, $h, 1.6, 'DF');
        $this->SetXY($x + 4, $y + 3);
        $this->SetFont('Helvetica', 'B', 8.5);
        $this->color(self::ACCENT);
        $this->cellText($w - 8, 4.5, mb_strtoupper($title), 'L', false, 0, 1);
        $this->Ln(1);
        $this->SetFont('Helvetica', '', 8.5);
        foreach ($lines as $l) {
            $this->SetX($x + 4);
            $this->color(self::ACCENT, 'fill');
            $this->Rect($x + 4.6, $this->GetY() + 1.7, 1.1, 1.1, 'F');
            $this->SetX($x + 8);
            $this->color(self::BODY);
            $this->MultiCell($w - 12, $lineH, self::tx($l));
        }
        $this->SetY($y + $h + 4);
    }

    /**
     * Tabla.
     * $cols: [['label', width (proporción o mm), align, (opcional) 'bar' => true]]
     * $rows: listas de valores ya formateados (string). Un valor puede ser
     *        ['text' => , 'color' => rgb, 'bold' => bool, 'bar' => 0..1]
     * $opts: 'total' => fila final destacada, 'font' => tamaño, 'rowH' => alto, 'x' / 'width' para tablas parciales
     */
    public function table(array $cols, array $rows, array $opts = []): void
    {
        $x0 = $opts['x'] ?? $this->lMargin;
        $tw = $opts['width'] ?? $this->contentWidth();
        $font = $opts['font'] ?? 8;
        $rowH = $opts['rowH'] ?? 6;
        $sum = array_sum(array_column($cols, 1));
        $widths = array_map(static fn($c) => $c[1] / $sum * $tw, $cols);

        $header = function () use ($cols, $widths, $x0, $font) {
            $this->SetX($x0);
            $this->SetFont('Helvetica', 'B', $font - 0.8);
            $this->color(self::INK, 'fill');
            $this->SetTextColor(255, 255, 255);
            foreach ($cols as $i => $c) {
                $this->cellText($widths[$i], 6.5, ' ' . mb_strtoupper($c[0]) . ' ', $c[2] ?? 'L', true);
            }
            $this->Ln();
        };

        $this->ensureSpace(6.5 + $rowH * min(3, max(1, count($rows))));
        $header();

        if (!$rows) {
            $this->SetX($x0);
            $this->SetFont('Helvetica', 'I', $font);
            $this->color(self::MUTED);
            $this->cellText($tw, 9, $opts['empty'] ?? 'Sin datos en el período', 'C', false, 'B', 1);
            $this->Ln(4);
            return;
        }

        $all = $rows;
        if (!empty($opts['total'])) {
            $all[] = ['__total' => true, 'cells' => $opts['total']];
        }

        foreach ($all as $n => $row) {
            $isTotal = isset($row['__total']);
            $cells = $isTotal ? $row['cells'] : $row;
            if ($this->GetY() + $rowH > $this->PageBreakTrigger) {
                $this->AddPage($this->CurOrientation);
                $header();
            }
            $y = $this->GetY();
            if ($isTotal) {
                $this->color(self::SOFT, 'fill');
                $this->Rect($x0, $y, $tw, $rowH, 'F');
                $this->color(self::INK, 'draw');
                $this->SetLineWidth(0.35);
                $this->Line($x0, $y, $x0 + $tw, $y);
            } elseif ($n % 2 === 1) {
                $this->color(self::ZEBRA, 'fill');
                $this->Rect($x0, $y, $tw, $rowH, 'F');
            }
            $this->SetX($x0);
            foreach (array_values($cells) as $i => $cell) {
                $cw = $widths[$i] ?? 0;
                $spec = is_array($cell) ? $cell : ['text' => (string)$cell];
                $cx = $this->GetX();
                if (isset($spec['bar'])) {
                    $ratio = max(0, min(1, (float)$spec['bar']));
                    $this->color($spec['barColor'] ?? self::ACCENT2, 'fill');
                    $textW = ($spec['text'] ?? '') !== '' ? 15 : 0;
                    $bw = max(0.01, ($cw - 3 - $textW) * $ratio);
                    $this->Rect($cx + 1.5, $y + $rowH / 2 - 1.3, $bw, 2.6, 'F');
                    if (($spec['text'] ?? '') !== '') {
                        $this->SetFont('Helvetica', 'B', $font - 1);
                        $this->color(self::BODY);
                        $this->SetXY($cx, $y);
                        $this->cellText($cw, $rowH, $spec['text'] . ' ', 'R');
                    } else {
                        $this->SetX($cx + $cw);
                    }
                    continue;
                }
                $this->SetFont('Helvetica', ($isTotal || !empty($spec['bold'])) ? 'B' : '', $font);
                $this->color($spec['color'] ?? ($isTotal ? self::INK : self::BODY));
                $this->cellText($cw, $rowH, ' ' . $this->fit($spec['text'] ?? '', $cw - 1) . ' ', $cols[$i][2] ?? 'L');
            }
            $this->Ln();
            if (!$isTotal) {
                $this->color(self::LINE, 'draw');
                $this->SetLineWidth(0.15);
                $this->Line($x0, $this->GetY(), $x0 + $tw, $this->GetY());
            }
        }
        $this->Ln(4);
    }

    /**
     * Gráfica de barras verticales.
     * $series: [['name' => , 'values' => [...], 'color' => rgb]]
     */
    public function barChart(array $labels, array $series, array $opts = []): void
    {
        $h = $opts['height'] ?? 52;
        $w = $opts['width'] ?? $this->contentWidth();
        $x0 = $opts['x'] ?? $this->lMargin;
        $format = $opts['format'] ?? 'money';
        $this->ensureSpace($h + 12);
        $y0 = $this->GetY();

        $max = 0;
        foreach ($series as $s) {
            $max = max($max, ...array_map('floatval', $s['values'] ?: [0]));
        }
        $nice = self::niceMax($max);
        $axisW = 14;
        $plotX = $x0 + $axisW;
        $plotW = $w - $axisW;
        $legendH = count($series) > 1 ? 6 : 0;
        $plotY = $y0 + $legendH;
        $plotH = $h - 8 - $legendH;

        // Leyenda
        if ($legendH) {
            $lx = $plotX;
            $this->SetFont('Helvetica', '', 7);
            foreach ($series as $s) {
                $this->color($s['color'], 'fill');
                $this->Rect($lx, $y0 + 1.3, 2.6, 2.6, 'F');
                $this->color(self::BODY);
                $this->SetXY($lx + 3.5, $y0);
                $lw = $this->GetStringWidth(self::tx($s['name'])) + 2;
                $this->cellText($lw, 5, $s['name']);
                $lx += $lw + 7;
            }
        }

        // Rejilla y eje
        $this->SetFont('Helvetica', '', 6.3);
        for ($i = 0; $i <= 4; $i++) {
            $gy = $plotY + $plotH - $plotH * $i / 4;
            $this->color(self::LINE, 'draw');
            $this->SetLineWidth($i === 0 ? 0.3 : 0.12);
            $this->Line($plotX, $gy, $plotX + $plotW, $gy);
            $this->color(self::MUTED);
            $this->SetXY($x0, $gy - 2);
            $v = $nice * $i / 4;
            $this->cellText($axisW - 1.5, 4, $format === 'money' ? self::short($v, '$') : self::short($v), 'R');
        }

        $n = max(1, count($labels));
        $slot = $plotW / $n;
        $ns = count($series);
        $barW = min(9, $slot * 0.72 / $ns);
        $group = $barW * $ns;
        $everyLabel = (int)ceil($n / max(1, floor($plotW / 9)));
        $showValues = $opts['values'] ?? ($n <= 16 && $ns === 1);

        foreach ($labels as $i => $label) {
            $gx = $plotX + $slot * $i + ($slot - $group) / 2;
            foreach ($series as $k => $s) {
                $v = (float)($s['values'][$i] ?? 0);
                $bh = $nice > 0 ? $plotH * $v / $nice : 0;
                if ($bh > 0) {
                    $this->color($s['color'], 'fill');
                    $this->Rect($gx + $k * $barW, $plotY + $plotH - $bh, $barW - ($ns > 1 ? 0.4 : 0), $bh, 'F');
                }
                if ($showValues && $v > 0) {
                    $this->SetFont('Helvetica', 'B', 5.8);
                    $this->color(self::BODY);
                    $this->SetXY($gx + $k * $barW - 4, $plotY + $plotH - $bh - 3.6);
                    $this->cellText($barW + 8, 3.4, $format === 'money' ? self::short($v, '$') : self::short($v), 'C');
                }
            }
            if ($i % $everyLabel === 0) {
                $this->SetFont('Helvetica', '', 6.3);
                $this->color(self::MUTED);
                $this->SetXY($plotX + $slot * $i - 4, $plotY + $plotH + 1);
                $this->cellText($slot + 8, 4, (string)$label, 'C');
            }
        }

        $this->SetY($y0 + $h + 3);
    }

    /**
     * Barras horizontales de participación.
     * $items: [['label' => , 'value' => float, 'text' => string (opcional), 'color' => rgb (opcional)]]
     */
    public function shareBars(array $items, array $opts = []): void
    {
        $w = $opts['width'] ?? $this->contentWidth();
        $x0 = $opts['x'] ?? $this->lMargin;
        $labelW = $opts['labelW'] ?? $w * 0.32;
        $valueW = $opts['valueW'] ?? 34;
        $rowH = 6.2;
        $max = max(array_map(static fn($i) => (float)$i['value'], $items) ?: [0]) ?: 1;
        $this->ensureSpace(min(5, count($items)) * $rowH);
        foreach ($items as $k => $it) {
            $this->ensureSpace($rowH);
            $y = $this->GetY();
            $this->SetXY($x0, $y);
            $this->SetFont('Helvetica', '', 8);
            $this->color(self::BODY);
            $this->cellText($labelW, $rowH, $this->fit($it['label'], $labelW));
            $barMax = $w - $labelW - $valueW - 2;
            $this->color(self::SOFT, 'fill');
            $this->Rect($x0 + $labelW, $y + 1.6, $barMax, 3, 'F');
            $this->color($it['color'] ?? self::SERIES[$k % count(self::SERIES)], 'fill');
            $this->Rect($x0 + $labelW, $y + 1.6, max(0.2, $barMax * (float)$it['value'] / $max), 3, 'F');
            $this->SetXY($x0 + $w - $valueW, $y);
            $this->SetFont('Helvetica', 'B', 8);
            $this->color(self::INK);
            $this->cellText($valueW, $rowH, $it['text'] ?? self::money((float)$it['value']), 'R');
            $this->SetY($y + $rowH);
        }
        $this->Ln(3);
    }

    /** Nota pequeña en gris */
    public function note(string $text): void
    {
        $this->SetFont('Helvetica', 'I', 7.2);
        $this->color(self::MUTED);
        $this->MultiCell($this->contentWidth(), 3.6, self::tx($text));
        $this->Ln(2);
    }

    public static function niceMax(float $v): float
    {
        if ($v <= 0) {
            return 4;
        }
        $exp = 10 ** floor(log10($v));
        foreach ([1, 1.2, 1.6, 2, 2.4, 3, 4, 5, 6, 8, 10] as $m) {
            if ($m * $exp >= $v) {
                return $m * $exp;
            }
        }
        return 10 * $exp;
    }

    public static function short(float $v, string $prefix = ''): string
    {
        if ($v >= 1000000) {
            return $prefix . rtrim(rtrim(number_format($v / 1000000, 1), '0'), '.') . 'M';
        }
        if ($v >= 10000) {
            return $prefix . number_format($v / 1000, 0) . 'k';
        }
        if ($v >= 1000) {
            return $prefix . rtrim(rtrim(number_format($v / 1000, 1), '0'), '.') . 'k';
        }
        return $prefix . number_format($v, $v == floor($v) ? 0 : 1);
    }
}
