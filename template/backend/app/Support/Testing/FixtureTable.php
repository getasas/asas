<?php

declare(strict_types=1);

namespace App\Support\Testing;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * For tests only: a table a module's tests need but its migrations do not ship (a fixture model's table).
 *
 * MySQL commits the open transaction on any CREATE TABLE, which would end RefreshDatabase's test transaction
 * and break every savepoint after it. So on a server database the table is created on a second connection to
 * the same database, once; the test's own transaction is never touched. migrate:fresh drops it at the next run.
 * On sqlite (in memory, one connection) DDL is transactional, so it is created on the default connection.
 */
final class FixtureTable
{
    public static function ensure(string $table, Closure $columns): void
    {
        $default = DB::getDefaultConnection();

        if (DB::connection($default)->getDriverName() === 'sqlite') {
            if (! Schema::hasTable($table)) {
                Schema::create($table, $columns);
            }

            return;
        }

        $fixtures = $default.'_fixtures';

        if (config("database.connections.{$fixtures}") === null) {
            config(["database.connections.{$fixtures}" => config("database.connections.{$default}")]);
        }

        $schema = Schema::connection($fixtures);

        if (! $schema->hasTable($table)) {
            $schema->create($table, $columns);
        }
    }
}
