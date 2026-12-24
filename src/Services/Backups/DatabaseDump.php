<?php

namespace Creopse\Creopse\Services\Backups;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PDO;
use Pdo\Mysql;
use PDOStatement;
use RuntimeException;

/**
 * Writes the database in a SQL file, and reads it back. In PHP only: many
 * hosts have neither mysqldump nor the right to run a program.
 *
 * Any MySQL client can read the file. A comment line with a random mark ends
 * each statement, to find them again whatever the texts of the site contain.
 */
class DatabaseDump
{
    private const ROWS_PER_STATEMENT = 200;

    private const BYTES_PER_STATEMENT = 512 * 1024;

    /**
     * What has no meaning later: the tables are kept, without their rows.
     * Waiting jobs would run again, and send again what was already sent.
     */
    private const WITHOUT_ROWS = [
        'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'password_reset_tokens', 'login_codes',
    ];

    /**
     * @param  callable(int): void  $onProgress  receives a percentage
     * @return int the number of tables
     */
    public function write(string $file, callable $onProgress): int
    {
        $connection = $this->connection();
        $output = fopen($file, 'w');

        if ($output === false) {
            throw new RuntimeException("Cannot write {$file}");
        }

        $mark = '-- '.Str::random(24);

        try {
            $this->put($output, "-- Creopse backup, {$connection->getDriverName()}\n{$mark}\n");

            // One state of the site, whatever is written meanwhile
            $tables = $connection->transaction(fn () => $this->inUtc($connection, function () use ($connection, $output, $mark, $onProgress) {
                foreach ($this->isMySql($connection) ? [
                    'SET NAMES '.($connection->getConfig('charset') ?: 'utf8mb4'),
                    "SET time_zone = '+00:00'",
                    "SET sql_mode = 'NO_AUTO_VALUE_ON_ZERO'",
                    'SET foreign_key_checks = 0',
                    'SET unique_checks = 0',
                ] : [] as $statement) {
                    $this->putStatement($output, $statement, $mark);
                }

                $tables = $this->tables($connection);

                foreach ($tables as $index => $table) {
                    $onProgress((int) floor($index * 100 / count($tables)));
                    $this->putStatement($output, 'DROP TABLE IF EXISTS '.$this->quoteName($connection, $table), $mark);
                    $this->putStatement($output, $this->definition($connection, $table), $mark);

                    if (! in_array(Str::after($table, $connection->getTablePrefix()), self::WITHOUT_ROWS, true)) {
                        $this->putRows($output, $connection, $table, $mark, fn () => $onProgress((int) floor($index * 100 / count($tables))));
                    }
                }

                foreach ($this->afterTables($connection) as $statement) {
                    $this->putStatement($output, $statement, $mark);
                }

                return $tables;
            }));

            if ($this->isMySql($connection)) {
                $this->putStatement($output, 'SET foreign_key_checks = 1', $mark);
                $this->putStatement($output, 'SET unique_checks = 1', $mark);
            }

            $this->put($output, "-- End\n");
        } finally {
            fclose($output);
        }

        return count($tables);
    }

    /**
     * Whether the file is whole. To know before the current tables are dropped.
     */
    public function isComplete(string $file): bool
    {
        return is_file($file) && filesize($file) > 40 && file_get_contents($file, offset: filesize($file) - 7) === "-- End\n";
    }

    /**
     * Replace the whole database with that of the file.
     */
    public function restore(string $file): void
    {
        $connection = $this->connection();
        $input = fopen($file, 'r');

        if ($input === false) {
            throw new RuntimeException("Cannot read {$file}");
        }

        try {
            fgets($input);
            $mark = (string) fgets($input);

            $this->dropAll($connection);

            $statement = '';

            while (($line = fgets($input)) !== false) {
                if ($line !== $mark) {
                    $statement .= $line;

                    continue;
                }

                // Not a prepared statement: a text can contain a ?
                $connection->getPdo()->exec($statement);
                $statement = '';
            }
        } finally {
            fclose($input);
            // The session was changed by the first statements of the file
            if ($connection->transactionLevel() === 0) {
                $connection->reconnect();
            }
        }
    }

    /**
     * Roughly what the database weighs, or 0 when it is not known.
     */
    public function size(): int
    {
        $connection = $this->connection();

        return $this->isMySql($connection) ? (int) $connection->scalar(
            'select sum(data_length) from information_schema.tables where table_schema = database()'
        ) : 0;
    }

    public function driver(): string
    {
        // Laravel has a driver of its own for MariaDB, and reads both the same
        return $this->isMySql($this->connection()) ? 'mysql' : $this->connection()->getDriverName();
    }

    private function connection(): Connection
    {
        $connection = DB::connection();

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb', 'sqlite'], true)) {
            throw new BackupException(
                BackupException::UNSUPPORTED_DATABASE,
                "The backups do not support {$connection->getDriverName()} databases"
            );
        }

        return $connection;
    }

    private function isMySql(Connection $connection): bool
    {
        return in_array($connection->getDriverName(), ['mysql', 'mariadb'], true);
    }

    /**
     * MySQL gives the dates of some columns in the time zone of the session.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function inUtc(Connection $connection, callable $callback): mixed
    {
        if (! $this->isMySql($connection)) {
            return $callback();
        }

        $timeZone = $connection->scalar('select @@session.time_zone');
        $connection->statement("SET time_zone = '+00:00'");

        try {
            return $callback();
        } finally {
            $connection->statement('SET time_zone = '.$connection->getPdo()->quote($timeZone));
        }
    }

    /**
     * With a prefix, the database can also hold another site: it is left out.
     *
     * @return list<string>
     */
    private function tables(Connection $connection, bool $views = false): array
    {
        $rows = $this->isMySql($connection)
            ? $this->query($connection, 'SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM)
            : $this->query($connection, "SELECT name, CASE type WHEN 'view' THEN 'VIEW' ELSE 'BASE TABLE' END FROM sqlite_master WHERE type IN ('table', 'view') AND name NOT LIKE 'sqlite_%' ORDER BY rowid")->fetchAll(PDO::FETCH_NUM);

        $prefix = $connection->getTablePrefix();

        return array_values(array_map(
            fn (array $row) => $row[0],
            array_filter($rows, fn (array $row) => $row[1] === ($views ? 'VIEW' : 'BASE TABLE') && str_starts_with($row[0], $prefix))
        ));
    }

    private function definition(Connection $connection, string $table): string
    {
        return $this->isMySql($connection)
            ? $this->query($connection, 'SHOW CREATE TABLE '.$this->quoteName($connection, $table))->fetch(PDO::FETCH_NUM)[1]
            : $this->query($connection, "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ".$connection->getPdo()->quote($table))->fetchColumn();
    }

    /**
     * What reads the tables, and is created once they are all there.
     *
     * @return list<string>
     */
    private function afterTables(Connection $connection): array
    {
        if (! $this->isMySql($connection)) {
            return $this->query($connection, "SELECT sql FROM sqlite_master WHERE type IN ('index', 'view', 'trigger') AND sql IS NOT NULL ORDER BY rowid")
                ->fetchAll(PDO::FETCH_COLUMN);
        }

        $statements = [];

        foreach ($this->tables($connection, views: true) as $view) {
            $name = $this->quoteName($connection, $view);
            $definition = $this->query($connection, "SHOW CREATE VIEW {$name}")->fetch(PDO::FETCH_NUM)[1];
            $statements[] = "DROP VIEW IF EXISTS {$name}";
            // The account that made it may not exist where it is restored
            $statements[] = preg_replace('/ DEFINER=`[^`]*`@`[^`]*`/', '', $definition, 1);
        }

        return $statements;
    }

    /**
     * @param  resource  $output
     * @param  callable(): void  $onRows
     */
    private function putRows($output, Connection $connection, string $table, string $mark, callable $onRows): void
    {
        // The database computes the other columns, and refuses a value
        $columns = array_values(array_map(
            fn (array $column) => $this->quoteName($connection, $column['name']),
            array_filter(
                Schema::connection($connection->getName())->getColumns(Str::after($table, $connection->getTablePrefix())),
                fn (array $column) => ($column['generation'] ?? null) === null
            )
        ));
        $columns = implode(', ', $columns);
        $name = $this->quoteName($connection, $table);
        $insert = "INSERT INTO {$name} ({$columns}) VALUES\n";
        $pdo = $connection->getPdo();
        $rows = [];
        $bytes = 0;

        $this->unbuffered($connection, function () use ($connection, $pdo, $columns, $name, $insert, $output, $mark, $onRows, &$rows, &$bytes) {
            $result = $this->query($connection, "SELECT {$columns} FROM {$name}");

            while (($row = $result->fetch(PDO::FETCH_NUM)) !== false) {
                $rows[] = $line = '('.implode(', ', array_map(fn ($value) => $this->quoteValue($connection, $pdo, $value), $row)).')';
                $bytes += strlen($line);

                if (count($rows) >= self::ROWS_PER_STATEMENT || $bytes >= self::BYTES_PER_STATEMENT) {
                    $this->putStatement($output, $insert.implode(",\n", $rows), $mark);
                    $rows = [];
                    $bytes = 0;
                    $onRows();
                }
            }

            $result->closeCursor();
        });

        if ($rows !== []) {
            $this->putStatement($output, $insert.implode(",\n", $rows), $mark);
        }
    }

    /**
     * Read the rows one by one: a long table does not fit in memory.
     */
    private function unbuffered(Connection $connection, callable $callback): void
    {
        if (! $this->isMySql($connection)) {
            $callback();

            return;
        }

        $attribute = PHP_VERSION_ID >= 80400 ? Mysql::ATTR_USE_BUFFERED_QUERY : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;
        $connection->getPdo()->setAttribute($attribute, false);

        try {
            $callback();
        } finally {
            $connection->getPdo()->setAttribute($attribute, true);
        }
    }

    private function quoteValue(Connection $connection, PDO $pdo, mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_int($value) || is_bool($value)) {
            return (string) (int) $value;
        }

        if (is_float($value)) {
            return var_export($value, true);
        }

        // Not a text: written as it is, it would not survive the file
        if ($value !== '' && (! mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0"))) {
            return $this->isMySql($connection) ? '0x'.bin2hex($value) : "X'".bin2hex($value)."'";
        }

        return $pdo->quote($value);
    }

    private function quoteName(Connection $connection, string $name): string
    {
        return $this->isMySql($connection) ? '`'.str_replace('`', '``', $name).'`' : '"'.str_replace('"', '""', $name).'"';
    }

    private function dropAll(Connection $connection): void
    {
        // SQLite ignores the first in a transaction, and the second outside of one
        $connection->getPdo()->exec($this->isMySql($connection) ? 'SET foreign_key_checks = 0' : 'PRAGMA foreign_keys = OFF; PRAGMA defer_foreign_keys = ON');

        foreach ($this->tables($connection, views: true) as $view) {
            $connection->getPdo()->exec('DROP VIEW IF EXISTS '.$this->quoteName($connection, $view));
        }

        foreach ($this->tables($connection) as $table) {
            $connection->getPdo()->exec('DROP TABLE IF EXISTS '.$this->quoteName($connection, $table));
        }
    }

    private function query(Connection $connection, string $sql): PDOStatement
    {
        $statement = $connection->getPdo()->query($sql);

        if ($statement === false) {
            throw new RuntimeException('The database refused a query of the backup');
        }

        return $statement;
    }

    /**
     * @param  resource  $output
     */
    private function putStatement($output, string $statement, string $mark): void
    {
        $this->put($output, "{$statement};\n{$mark}\n");
    }

    /**
     * @param  resource  $output
     */
    private function put($output, string $text): void
    {
        if (fwrite($output, $text) !== strlen($text)) {
            throw new RuntimeException('The backup could not be written, the disk may be full');
        }
    }
}
