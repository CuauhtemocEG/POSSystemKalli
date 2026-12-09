<?php
/**
 * EscPosText — Convierte comandos ESC/POS en líneas de texto con formato.
 *
 * Se usa para enviar por correo exactamente el mismo contenido del ticket térmico.
 * Interpreta alineación (ESC a), negrita (ESC E / ESC !), doble ancho/alto (ESC ! / GS !)
 * y saltos de línea; las imágenes (GS v 0, ESC *) se omiten porque el correo
 * muestra el logo aparte, y el corte de papel (GS V) termina el ticket.
 *
 * Cada línea: ['text' => string, 'align' => left|center|right, 'bold' => bool, 'wide' => bool, 'tall' => bool]
 */

namespace POS\Printing;

final class EscPosText
{
    public static function lines(string $bytes): array
    {
        $out = [];
        $st = self::reset();
        $buf = '';
        $lineStyle = null;
        $n = strlen($bytes);
        $at = static fn(int $k) => $k < $n ? ord($bytes[$k]) : 0;

        $flush = function (bool $blank) use (&$out, &$buf, &$lineStyle, &$st) {
            if ($buf === '' && !$blank) {
                return;
            }
            $style = $lineStyle ?? $st;
            $out[] = [
                'text'  => rtrim($buf),
                'align' => $style['align'],
                'bold'  => $style['bold'],
                'wide'  => $style['wide'],
                'tall'  => $style['tall'],
            ];
            $buf = '';
            $lineStyle = null;
        };

        for ($i = 0; $i < $n;) {
            $b = ord($bytes[$i]);
            if ($b === 0x0A) { $flush(true); $i++; continue; }
            if ($b === 0x0D) { $i++; continue; }
            if ($b === 0x1B) {
                $c = $at($i + 1);
                switch ($c) {
                    case 0x40: $flush(false); $st = self::reset(); $i += 2; continue 2;
                    case 0x61: $st['align'] = ['left', 'center', 'right'][$at($i + 2) % 48] ?? 'left'; $i += 3; continue 2;
                    case 0x21:
                        $v = $at($i + 2);
                        $st['bold'] = (bool)($v & 8);
                        $st['tall'] = (bool)($v & 16);
                        $st['wide'] = (bool)($v & 32);
                        $i += 3;
                        continue 2;
                    case 0x45: $st['bold'] = (bool)($at($i + 2) & 1); $i += 3; continue 2;
                    case 0x64: $flush(false); $i += 3; continue 2;
                    case 0x32: $i += 2; continue 2;
                    case 0x2A:
                        $m = $at($i + 2);
                        $cols = $at($i + 3) + $at($i + 4) * 256;
                        $i += 5 + $cols * (($m === 32 || $m === 33) ? 3 : 1);
                        continue 2;
                    default: $i += 3; continue 2;
                }
            }
            if ($b === 0x1D) {
                $c = $at($i + 1);
                if ($c === 0x56) { $flush(false); break; }                    // corte: fin del ticket
                if ($c === 0x76 && $at($i + 2) === 0x30) {                    // imagen raster
                    $wb = $at($i + 4) + $at($i + 5) * 256;
                    $h = $at($i + 6) + $at($i + 7) * 256;
                    $i += 8 + $wb * $h;
                    continue;
                }
                if ($c === 0x21) {
                    $v = $at($i + 2);
                    $st['wide'] = ($v >> 4) > 0;
                    $st['tall'] = ($v & 7) > 0;
                }
                $i += 3;
                continue;
            }
            if ($b >= 0x20) {
                if ($buf === '') {
                    $lineStyle = $st;
                } elseif ($st['bold']) {
                    $lineStyle['bold'] = true;
                }
                $buf .= $b < 0x7F ? chr($b) : mb_convert_encoding(chr($b), 'UTF-8', 'ISO-8859-1');
            }
            $i++;
        }
        $flush(false);

        // Quita líneas en blanco al inicio y al final, y colapsa blancos repetidos
        $clean = [];
        foreach ($out as $line) {
            $blank = trim($line['text']) === '';
            if ($blank && (!$clean || trim(end($clean)['text']) === '')) {
                continue;
            }
            $clean[] = $line;
        }
        while ($clean && trim(end($clean)['text']) === '') {
            array_pop($clean);
        }
        return $clean;
    }

    /** Versión en texto plano (ancho fijo) */
    public static function plain(array $lines, int $cols = 48): string
    {
        $txt = [];
        foreach ($lines as $l) {
            $t = $l['text'];
            $len = mb_strlen($t) * ($l['wide'] ? 2 : 1);
            $pad = max(0, $cols - $len);
            $t = match ($l['align']) {
                'center' => str_repeat(' ', intdiv($pad, 2)) . $t,
                'right'  => str_repeat(' ', $pad) . $t,
                default  => $t,
            };
            $txt[] = rtrim($t);
        }
        return implode("\n", $txt);
    }

    private static function reset(): array
    {
        return ['align' => 'left', 'bold' => false, 'wide' => false, 'tall' => false];
    }
}
