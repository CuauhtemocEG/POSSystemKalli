<?php
namespace POS\Auth;

/**
 * Límite de intentos de inicio de sesión, sin tablas nuevas: guarda contadores en archivos
 * dentro de storage/cache/login_throttle (carpeta bloqueada por .htaccess).
 *
 * Dos llaves por intento fallido:
 *  - usuario + IP: se bloquea al llegar a MAX_LOGIN_ATTEMPTS (por defecto 5) durante LOGIN_LOCKOUT_TIME.
 *  - solo IP: límite más alto (x6), porque en un restaurante varias tablets salen por la misma IP
 *    y no se debe bloquear a todo el equipo por los errores de una persona.
 * Un inicio de sesión correcto borra el contador de esa combinación usuario + IP.
 */
class LoginThrottle
{
    private string $dir;
    private int $maxAttempts;
    private int $lockSeconds;
    private int $ipMultiplier = 6;

    public function __construct(?string $dir = null, ?int $maxAttempts = null, ?int $lockSeconds = null)
    {
        $this->dir = $dir ?? (\defined('APP_ROOT') ? APP_ROOT : \dirname(__DIR__, 2)) . '/storage/cache/login_throttle';
        $this->maxAttempts = max(1, $maxAttempts ?? (\defined('MAX_LOGIN_ATTEMPTS') ? MAX_LOGIN_ATTEMPTS : 5));
        $this->lockSeconds = max(30, $lockSeconds ?? (\defined('LOGIN_LOCKOUT_TIME') ? LOGIN_LOCKOUT_TIME : 900));
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0700, true);
        }
    }

    /** Segundos de bloqueo restantes para este usuario/IP (0 = puede intentar). */
    public function lockedFor(string $login, string $ip): int
    {
        $now = time();
        $wait = 0;
        foreach ($this->keys($login, $ip) as [$key, $limit]) {
            $d = $this->read($key);
            if ($d['locked_until'] > $now) {
                $wait = max($wait, $d['locked_until'] - $now);
            } elseif ($d['count'] >= $limit && $d['first'] + $this->lockSeconds > $now) {
                $wait = max($wait, $d['first'] + $this->lockSeconds - $now);
            }
        }
        return $wait;
    }

    /**
     * Registra un intento fallido.
     * @return array{remaining:int, locked_for:int} intentos que le quedan al usuario y bloqueo resultante
     */
    public function fail(string $login, string $ip): array
    {
        $now = time();
        $remaining = $this->maxAttempts;
        foreach ($this->keys($login, $ip) as $i => [$key, $limit]) {
            $d = $this->update($key, function (array $d) use ($now, $limit) {
                // La ventana se reinicia cuando pasó el tiempo de bloqueo desde el primer fallo
                if ($d['first'] + $this->lockSeconds <= $now && $d['locked_until'] <= $now) {
                    $d = ['count' => 0, 'first' => $now, 'locked_until' => 0];
                }
                $d['count']++;
                if ($d['count'] >= $limit) {
                    $d['locked_until'] = $now + $this->lockSeconds;
                }
                return $d;
            });
            if ($i === 0) {
                $remaining = max(0, $limit - $d['count']);
            }
        }
        return ['remaining' => $remaining, 'locked_for' => $this->lockedFor($login, $ip)];
    }

    /** Inicio de sesión correcto: olvida los fallos de este usuario en esta IP. */
    public function clear(string $login, string $ip): void
    {
        [$userKey] = $this->keys($login, $ip)[0];
        @unlink($this->path($userKey));
    }

    public function maxAttempts(): int
    {
        return $this->maxAttempts;
    }

    /** Borra archivos viejos de vez en cuando para que la carpeta no crezca. */
    public function gc(): void
    {
        $limit = time() - 2 * $this->lockSeconds;
        foreach (glob($this->dir . '/*.json') ?: [] as $f) {
            if (@filemtime($f) < $limit) {
                @unlink($f);
            }
        }
    }

    /** @return array<int, array{0:string,1:int}> */
    private function keys(string $login, string $ip): array
    {
        $login = mb_strtolower(trim($login));
        return [
            ['u_' . hash('sha256', $login . '|' . $ip), $this->maxAttempts],
            ['ip_' . hash('sha256', $ip), $this->maxAttempts * $this->ipMultiplier],
        ];
    }

    private function path(string $key): string
    {
        return $this->dir . '/' . $key . '.json';
    }

    private function read(string $key): array
    {
        $raw = @file_get_contents($this->path($key));
        $d = $raw ? json_decode($raw, true) : null;
        return \is_array($d) ? $d + ['count' => 0, 'first' => 0, 'locked_until' => 0]
                             : ['count' => 0, 'first' => 0, 'locked_until' => 0];
    }

    private function update(string $key, callable $fn): array
    {
        $fh = @fopen($this->path($key), 'c+');
        if (!$fh) {
            // Sin escritura no se puede limitar; se registra para que el administrador lo note
            error_log('[login-throttle] no se pudo escribir en ' . $this->dir);
            return $fn(['count' => 0, 'first' => time(), 'locked_until' => 0]);
        }
        flock($fh, LOCK_EX);
        $raw = stream_get_contents($fh);
        $d = $raw ? json_decode($raw, true) : null;
        $d = \is_array($d) ? $d + ['count' => 0, 'first' => 0, 'locked_until' => 0]
                           : ['count' => 0, 'first' => 0, 'locked_until' => 0];
        $d = $fn($d);
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($d));
        fflush($fh);
        flock($fh, LOCK_UN);
        fclose($fh);
        return $d;
    }
}
