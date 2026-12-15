<?php

use Illuminate\Support\Facades\Schema;

// #1032: the indexes the reads of tables that only grow lean on.

function indexedColumnSets(string $table): array
{
    return collect(Schema::getIndexes($table))->map(fn (array $index) => $index['columns'])->values()->all();
}

it('indexes the lookups on tables that only grow', function (string $table, array $columns) {
    expect(indexedColumnSets($table))->toContain($columns);
})->with([
    'a capture player by its game ID' => ['practice_capture_players', ['game_id', 'platform_id']],
    'the audit log by action, newest first' => ['audit_log', ['action', 'created_at']],
    'read notifications, for the prune' => ['notifications', ['read_at']],
    'troopers by their Cav billet' => ['troopers', ['cav_position_id']],
]);
