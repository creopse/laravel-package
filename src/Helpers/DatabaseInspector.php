<?php

namespace Creopse\Creopse\Helpers;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PDOException;
use Throwable;

/**
 * What the installer has to know about the database it was given
 */
class DatabaseInspector
{
    /** Tells a database of Creopse from the one of another Laravel project */
    private const OWN_MIGRATION = '2024_03_01_233624_create_app_settings_table';

    /** Nothing in it, or no such database yet */
    public const EMPTY = 'empty';

    /** Tables of Creopse, and no account: an installation that did not end */
    public const STARTED = 'started';

    /** A site with its accounts */
    public const SITE = 'site';

    /** Tables of something else */
    public const OTHER = 'other';

    /**
     * @param  array{host: string, port: int|string, username: string, password?: string|null}  $server
     */
    public static function connect(array $server): Connection
    {
        return DriverManager::getConnection([
            'driver' => 'pdo_mysql',
            'host' => $server['host'] === 'localhost' ? '127.0.0.1' : $server['host'],
            'port' => (int) $server['port'],
            'user' => $server['username'],
            'password' => (string) ($server['password'] ?? ''),
            'charset' => 'utf8mb4',
            'driverOptions' => [\PDO::ATTR_TIMEOUT => 10],
        ]);
    }

    /**
     * @return array{database_exists: bool, table_count: int, state: string}
     */
    public static function inspect(Connection $connection, string $database): array
    {
        $exists = (bool) $connection->fetchOne(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?',
            [$database]
        );

        $tables = $connection->fetchFirstColumn(
            'SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ?',
            [$database]
        );

        return [
            'database_exists' => $exists,
            'table_count' => count($tables),
            'state' => $tables === [] ? self::EMPTY : self::stateOf($connection, $database, $tables),
        ];
    }

    /**
     * The reason of a failure, for the person who installs the site
     */
    public static function reason(Throwable $error): ?ResponseErrorCode
    {
        for ($e = $error; $e !== null; $e = $e->getPrevious()) {
            if ($e instanceof PDOException) {
                return match ((int) ($e->errorInfo[1] ?? $e->getCode())) {
                    1045, 1698 => ResponseErrorCode::DATABASE_ACCESS_DENIED,
                    2002, 2003, 2005, 2006, 2013 => ResponseErrorCode::DATABASE_UNREACHABLE,
                    1044, 1142, 1227 => ResponseErrorCode::DATABASE_NOT_ALLOWED,
                    default => null,
                };
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $tables
     */
    private static function stateOf(Connection $connection, string $database, array $tables): string
    {
        $table = fn (string $name) => '`'.$database.'`.`'.$name.'`';

        if (! in_array('migrations', $tables, true)) {
            return self::OTHER;
        }

        $done = $connection->fetchFirstColumn('SELECT migration FROM '.$table('migrations'));

        if ($done !== [] && ! in_array(self::OWN_MIGRATION, $done, true)) {
            return self::OTHER;
        }

        return in_array('users', $tables, true) && $connection->fetchOne('SELECT COUNT(*) FROM '.$table('users'))
            ? self::SITE
            : self::STARTED;
    }
}
