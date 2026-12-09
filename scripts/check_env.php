<?php
/**
 * Verifica que .env y .env.example tengan las mismas variables.
 *   php scripts/check_env.php
 * Sale con código 1 si falta alguna (útil antes de desplegar).
 */
$root = dirname(__DIR__);
$keys = static function (string $file): array {
    if (!is_readable($file)) {
        fwrite(STDERR, "No se puede leer $file\n");
        exit(1);
    }
    preg_match_all('/^([A-Z][A-Z0-9_]*)=/m', file_get_contents($file), $m);
    return $m[1];
};
$example = $keys("$root/.env.example");
$env = $keys("$root/.env");
$missing = array_diff($example, $env);
$extra = array_diff($env, $example);

foreach ($missing as $k) echo "Falta en .env:          $k\n";
foreach ($extra as $k)   echo "No está en .env.example: $k\n";
if (!$missing && !$extra) {
    echo "OK: .env y .env.example tienen las mismas " . count($env) . " variables.\n";
}
exit($missing ? 1 : 0);
