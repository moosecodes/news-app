<?php

namespace App\Services\Analytics;

use Illuminate\Support\Facades\DB;

/**
 * Adds to counter columns with one upsert per chunk: new keys are inserted,
 * existing ones get the value added (not replaced).
 */
class Counters
{
    /**
     * @param  array<int, array<string, mixed>>  $rows  each row holds the key columns and the counts to add
     * @param  string[]  $uniqueBy
     * @param  string[]  $counters
     */
    public static function add(string $table, array $rows, array $uniqueBy, array $counters): void
    {
        if ($rows === []) {
            return;
        }

        $mysql = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
        $update = [];
        foreach ($counters as $column) {
            $update[$column] = DB::raw($mysql
                ? "`{$column}` + values(`{$column}`)"
                : "\"{$column}\" + excluded.\"{$column}\"");
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table($table)->upsert($chunk, $uniqueBy, $update);
        }
    }
}
