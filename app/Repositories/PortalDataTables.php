<?php

namespace App\Repositories;

use Closure;
use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every table of the portal's database, read and replaced as a whole, for the temporary data transfer between two
 * portals (Settings > Data transfer). Leaves out what belongs to one host only and is short-lived (sessions, the cache,
 * queued and failed jobs) and the migration list, which each portal keeps for itself.
 */
class PortalDataTables
{
    /** Never copied: per host, short-lived, or the schema's own bookkeeping. */
    public const LEFT_OUT = ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'];

    private const CHUNK = 500;

    /** @return list<string> the migrations this database has run, oldest first */
    public function migrations(): array
    {
        return DB::table('migrations')->orderBy('id')->pluck('migration')->all();
    }

    /**
     * The tables that travel, parents before children (by their foreign keys), each with its columns.
     *
     * @return array<string, list<string>>
     */
    public function tables(): array
    {
        $names = array_values(array_diff(Schema::getTableListing(schemaQualified: false), self::LEFT_OUT));
        sort($names);

        $parents = [];
        foreach ($names as $name) {
            $parents[$name] = array_values(array_unique(array_filter(
                array_map(fn (array $key) => $key['foreign_table'], Schema::getForeignKeys($name)),
                fn (string $parent) => $parent !== $name && in_array($parent, $names, true),
            )));
        }

        $ordered = [];
        $visiting = [];
        $visit = function (string $name) use (&$visit, &$ordered, &$visiting, $parents): void {
            if (isset($ordered[$name]) || isset($visiting[$name])) {
                return; // done, or a cycle: the caller's deferred checks cover it
            }
            $visiting[$name] = true;
            foreach ($parents[$name] as $parent) {
                $visit($parent);
            }
            $ordered[$name] = Schema::getColumnListing($name);
        };
        foreach ($names as $name) {
            $visit($name);
        }

        return $ordered;
    }

    public function count(string $table): int
    {
        return DB::table($table)->count();
    }

    /**
     * The table's rows in chunks, each row a list of values in `$columns` order. Ordered by the primary key (by every
     * column where there is none), so a large table is read a chunk at a time.
     *
     * @param  list<string>  $columns
     * @return Generator<int, list<list<mixed>>>
     */
    public function chunks(string $table, array $columns): Generator
    {
        $order = $this->primaryKey($table) ?: $columns;
        $offset = 0;

        do {
            $query = DB::table($table)->select($columns);
            foreach ($order as $column) {
                $query->orderBy($column);
            }
            $rows = $query->offset($offset)->limit(self::CHUNK)->get();
            if ($rows->isNotEmpty()) {
                yield $rows->map(fn (object $row) => array_values(array_map(fn (string $column) => $row->{$column}, $columns)))->all();
            }
            $offset += self::CHUNK;
        } while ($rows->count() === self::CHUNK);
    }

    /**
     * Empty every travelling table and fill it from `$fill`, all in one transaction: either the whole copy lands or
     * nothing changes. `$fill` is handed an insert callback, `(table, columns, rows)`, and calls it in file order.
     * Foreign keys are not checked while the copy goes in (rows of one table can point at a later one).
     *
     * @param  list<string>  $tables  the tables to empty, parents first
     * @param  Closure(Closure(string, list<string>, list<list<mixed>>): void): void  $fill
     */
    public function replace(array $tables, Closure $fill): void
    {
        $driver = DB::connection()->getDriverName();
        if ($driver === 'mysql' || $driver === 'mariadb') {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
        }

        try {
            DB::transaction(function () use ($tables, $fill, $driver) {
                if ($driver === 'sqlite') {
                    DB::statement('PRAGMA defer_foreign_keys = ON');
                }
                foreach (array_reverse($tables) as $table) {
                    DB::table($table)->delete();
                }

                $known = array_flip($tables);
                $fill(function (string $table, array $columns, array $rows) use ($known) {
                    if (! isset($known[$table])) {
                        return;
                    }
                    foreach (array_chunk($rows, 100) as $chunk) {
                        DB::table($table)->insert(array_map(fn (array $values) => array_combine($columns, $values), $chunk));
                    }
                });
            });
        } finally {
            if ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
            }
        }

        if ($driver === 'pgsql') {
            $this->resetPostgresSequences($tables);
        }
    }

    /** Everyone is signed out and the cache starts empty once another portal's data is in. */
    public function clearShortLived(): void
    {
        foreach (['sessions', 'cache', 'cache_locks'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->delete();
            }
        }
    }

    /** @return list<string> */
    private function primaryKey(string $table): array
    {
        foreach (Schema::getIndexes($table) as $index) {
            if ($index['primary'] ?? false) {
                return $index['columns'];
            }
        }

        return [];
    }

    /** @param list<string> $tables */
    private function resetPostgresSequences(array $tables): void
    {
        foreach ($tables as $table) {
            if (in_array('id', Schema::getColumnListing($table), true)) {
                DB::statement("SELECT setval(pg_get_serial_sequence('\"{$table}\"', 'id'), COALESCE((SELECT MAX(id) FROM \"{$table}\"), 0) + 1, false)");
            }
        }
    }
}
