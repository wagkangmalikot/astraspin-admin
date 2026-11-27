<?php

declare(strict_types=1);

/**
 * SQLite connection. The demo database lives in the system temp folder and is rebuilt
 * from seed data when it is missing or older than RESET_AFTER seconds, so the public
 * demo always returns to a clean state.
 */
final class Db
{
    private const RESET_AFTER = 6 * 60 * 60; // 6 hours

    private static ?PDO $pdo = null;

    public static function get(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $path = getenv('DB_PATH') ?: sys_get_temp_dir() . '/astraspin-admin.sqlite';
        $fresh = !is_file($path) || (time() - filemtime($path)) > self::RESET_AFTER;
        if ($fresh && is_file($path)) {
            unlink($path);
        }

        $pdo = new PDO('sqlite:' . $path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');

        if ($fresh) {
            Seed::run($pdo);
        }

        return self::$pdo = $pdo;
    }

    /** Run a query with bound parameters and return all rows. */
    public static function all(string $sql, array $params = []): array
    {
        $stmt = self::get()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $stmt = self::get()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $stmt = self::get()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    public static function run(string $sql, array $params = []): int
    {
        $stmt = self::get()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }
}
