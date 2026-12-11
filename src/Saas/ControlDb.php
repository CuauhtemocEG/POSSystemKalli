<?php
namespace POS\Saas;

/**
 * Conexión a la BD de control SaaS (SAAS_DB_NAME), independiente de la BD
 * del restaurante que usa conexion(). Una sola conexión por petición.
 */
final class ControlDb
{
    private static ?\PDO $pdo = null;

    public static function pdo(): \PDO
    {
        if (self::$pdo === null) {
            self::$pdo = new \PDO(
                'mysql:host=' . SAAS_DB_HOST . ';port=' . SAAS_DB_PORT . ';dbname=' . SAAS_DB_NAME . ';charset=utf8mb4',
                SAAS_DB_USER,
                SAAS_DB_PASS,
                [
                    \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                    \PDO::ATTR_EMULATE_PREPARES   => false,
                    \PDO::ATTR_TIMEOUT            => 5,
                ]
            );
            // Misma zona horaria que PHP: NOW() y date() coinciden
            self::$pdo->exec("SET time_zone = '" . date('P') . "'");
        }
        return self::$pdo;
    }

    /** Fecha y hora actual en el formato DATETIME de MySQL. */
    public static function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    public static function fetch(string $sql, array $params = []): ?array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        $row = $st->fetch();
        return $row === false ? null : $row;
    }

    public static function all(string $sql, array $params = []): array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public static function value(string $sql, array $params = [])
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        $v = $st->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function exec(string $sql, array $params = []): int
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st->rowCount();
    }

    public static function insert(string $sql, array $params = []): int
    {
        self::exec($sql, $params);
        return (int) self::pdo()->lastInsertId();
    }
}
