<?php
namespace POS\Gateway;

/**
 * Límite de peticiones por ventana fija (por defecto 60 s), con contadores en archivos
 * bloqueados con flock (storage/cache/ratelimit). Suficiente para un servidor;
 * al escalar a varios servidores, sustituir por Redis (INCR + EXPIRE) con la misma interfaz.
 */
final class RateLimiter
{
    private string $dir;

    public function __construct(?string $dir = null)
    {
        $this->dir = $dir ?? APP_ROOT . '/storage/cache/ratelimit';
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0700, true);
        }
    }

    /** @return array{allowed:bool,limit:int,remaining:int,reset:int} */
    public function hit(string $key, int $limit, int $window = 60): array
    {
        $now = time();
        $windowStart = $now - ($now % $window);
        $reset = $windowStart + $window;
        $count = 1;

        $fp = @fopen($this->dir . '/' . sha1($key) . '.json', 'c+');
        if ($fp !== false) {
            if (flock($fp, LOCK_EX)) {
                $data = json_decode((string) stream_get_contents($fp), true);
                $count = (is_array($data) && ($data['w'] ?? 0) === $windowStart) ? ((int) $data['c']) + 1 : 1;
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, json_encode(['w' => $windowStart, 'c' => $count]));
                fflush($fp);
                flock($fp, LOCK_UN);
            }
            fclose($fp);
        }

        return [
            'allowed'   => $count <= $limit,
            'limit'     => $limit,
            'remaining' => max(0, $limit - $count),
            'reset'     => $reset,
        ];
    }

    /** Borra contadores viejos (lo llama scripts/saas_cron.php). */
    public function purge(int $olderThanSeconds = 3600): int
    {
        $n = 0;
        foreach (glob($this->dir . '/*.json') ?: [] as $file) {
            if (filemtime($file) < time() - $olderThanSeconds && @unlink($file)) {
                $n++;
            }
        }
        return $n;
    }
}
