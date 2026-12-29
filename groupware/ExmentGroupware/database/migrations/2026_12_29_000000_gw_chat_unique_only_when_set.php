<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SQL Server only: the unique indexes of the chat leave out the rows without a value. An ordinary
 * one takes a single NULL there, so that the second group (its direct_key is empty) and the second
 * member of a room (its guest_id is empty) were refused. MySQL and MariaDB take any number of them:
 * nothing changes.
 *
 * Run again it changes nothing.
 */
return new class extends Migration
{
    /** [table, columns of the unique index, the column that may be empty] */
    private const INDEXES = [
        ['gw_chat_rooms', ['direct_key'], 'direct_key'],
        ['gw_chat_members', ['room_id', 'user_id'], 'user_id'],
        ['gw_chat_members', ['room_id', 'guest_id'], 'guest_id'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlsrv') {
            return;
        }
        foreach (self::INDEXES as [$table, $columns, $empty]) {
            if (Schema::hasTable($table)) {
                $this->leaveOutEmpty($table, $columns, $empty);
            }
        }
        if (Schema::hasTable('gw_chat_members')) {
            $this->indexOfRooms();
        }
    }

    public function down(): void
    {
        // with two empty ones the ordinary index cannot be made again
    }

    private function leaveOutEmpty(string $table, array $columns, string $empty): void
    {
        $same = array_values(array_filter($this->indexes($table), fn ($i) => $i['unique'] && $i['columns'] === $columns));
        $old = array_values(array_filter($same, fn ($i) => !$i['filter']));
        if (count($old) === 0 && count($same) > 0) {
            return;
        }
        // only where somebody took the index away: the rows are kept, and the table stays as it is
        $twice = DB::table($table)->select($columns)->whereNotNull($empty)->groupBy($columns)->havingRaw('count(*) > 1')->get()->count();
        if ($twice > 0) {
            \Log::warning('[ExmentGroupware] ' . $table . ': the unique index of ' . implode(', ', $columns) . ' was not made, ' . $twice . ' value(s) are there more than once.');

            return;
        }

        $full = DB::getTablePrefix() . $table;
        DB::transaction(function () use ($old, $full, $columns, $empty) {
            foreach ($old as $i) {
                DB::statement(
                    $i['constraint']
                    ? 'alter table ' . $this->quote($full) . ' drop constraint ' . $this->quote($i['name'])
                    : 'drop index ' . $this->quote($i['name']) . ' on ' . $this->quote($full)
                );
            }
            DB::statement(
                'create unique index ' . $this->quote($old[0]['name'] ?? $full . '_' . implode('_', $columns) . '_unique')
                . ' on ' . $this->quote($full) . ' (' . implode(', ', array_map([$this, 'quote'], $columns)) . ')'
                . ' where ' . $this->quote($empty) . ' is not null'
            );
        });
    }

    /** The members of a room were found with the unique indexes; one that leaves out rows does not serve for that. */
    private function indexOfRooms(): void
    {
        foreach ($this->indexes('gw_chat_members') as $i) {
            if (!$i['filter'] && ($i['columns'][0] ?? null) === 'room_id') {
                return;
            }
        }
        $full = DB::getTablePrefix() . 'gw_chat_members';
        DB::statement('create index ' . $this->quote($full . '_room_id_index') . ' on ' . $this->quote($full) . ' ([room_id])');
    }

    /** @return array<string, array{name: string, unique: bool, filter: bool, constraint: bool, columns: array<int, string>}> */
    private function indexes(string $table): array
    {
        $rows = DB::select(
            'select i.name, i.is_unique, i.has_filter, i.is_unique_constraint, c.name as column_name from sys.indexes i'
            . ' join sys.index_columns ic on ic.object_id = i.object_id and ic.index_id = i.index_id'
            . ' join sys.columns c on c.object_id = ic.object_id and c.column_id = ic.column_id'
            . ' where i.object_id = object_id(?) and i.is_primary_key = 0 and ic.key_ordinal > 0'
            . ' order by i.index_id, ic.key_ordinal',
            [DB::getTablePrefix() . $table]
        );
        $all = [];
        foreach ($rows as $row) {
            $all[$row->name] ??= [
                'name' => strval($row->name),
                'unique' => intval($row->is_unique) === 1,
                'filter' => intval($row->has_filter) === 1,
                'constraint' => intval($row->is_unique_constraint) === 1,
                'columns' => [],
            ];
            $all[$row->name]['columns'][] = strval($row->column_name);
        }

        return $all;
    }

    private function quote(string $name): string
    {
        return '[' . str_replace(']', ']]', $name) . ']';
    }
};
