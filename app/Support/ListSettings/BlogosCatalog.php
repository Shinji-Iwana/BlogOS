<?php

namespace App\Support\ListSettings;

use App\Support\DatabaseColumns;
use App\Support\DatabaseTables;
use App\Support\ValueLabels;

/**
 * BlogOS の DB のテーブルの構造（一覧の表示項目の設定。D-153）。DatabaseTables・DatabaseColumns から読む。
 *
 * つながり：
 *   1対1：外部キーと、外部キーの定義のない列（LOGICAL_KEYS。つながる先の列が1つの行に決まるものだけ）
 *   1対多：このテーブルを外部キーで指している列（指す列が一意なら1対1）
 */
final class BlogosCatalog implements Catalog
{
    public function sqlTable(string $table): string
    {
        return $table;
    }

    public function label(string $table): string
    {
        return DatabaseTables::label($table) ?? $table;
    }

    public function columns(string $table): array
    {
        $columns = [];
        foreach (DatabaseTables::columns($table) as $column) {
            if (DatabaseTables::secret($table, $column['name']) === null) {
                $columns[$column['name']] = self::type($column);
            }
        }

        return $columns;
    }

    public function nullable(string $table, string $column): bool
    {
        return (bool) (collect(DatabaseTables::columns($table))->firstWhere('name', $column)['nullable'] ?? true);
    }

    /**
     * DB の型を、一覧の項目の型にする（number・bool・date・datetime・text・long）
     *
     * @param  array<string, mixed>  $column
     */
    public static function type(array $column): string
    {
        $name = strtolower((string) $column['type_name']);
        $full = strtolower((string) ($column['type'] ?? $name));

        return match (true) {
            $name === 'tinyint' && str_starts_with($full, 'tinyint(1)'), $name === 'boolean', $name === 'bool' => 'bool',
            in_array($name, ['int', 'integer', 'bigint', 'smallint', 'mediumint', 'tinyint', 'decimal', 'float', 'double', 'numeric'], true) => 'number',
            $name === 'date' => 'date',
            in_array($name, ['datetime', 'timestamp'], true) => 'datetime',
            in_array($name, ['varchar', 'char', 'enum', 'set'], true) => 'text',
            default => 'long',
        };
    }

    public function primaryKey(string $table): ?string
    {
        return DatabaseTables::primaryKey($table);
    }

    public function nameColumn(string $table): ?string
    {
        return DatabaseTables::nameColumn($table);
    }

    public function columnName(string $table, string $column): string
    {
        return ColumnNames::name($table, $column);
    }

    public function choices(string $table, string $column): array
    {
        $labels = ValueLabels::parse(DatabaseColumns::describe($table, $column));
        // 「1 以上」「空」は範囲・区切りのための値のため、選ぶ値にしない
        unset($labels['空']);
        $labels = array_filter($labels, fn ($label, $value) => ! str_ends_with((string) $value, '以上'), ARRAY_FILTER_USE_BOTH);
        if ($labels === [] && ($this->columns($table)[$column] ?? null) === 'bool') {
            return ['1' => 'はい', '0' => 'いいえ'];
        }

        return array_map('strval', $labels);
    }

    public function relations(string $table): array
    {
        $relations = [];
        foreach (DatabaseTables::foreignKeys($table) as $column => $target) {
            if (($key = DatabaseTables::primaryKey($target)) !== null) {
                $relations[] = [$column, $target, $key];
            }
        }
        foreach (DatabaseTables::logicalKeys($table) as $column => [$target, $key, $many]) {
            if (! $many && DatabaseTables::exists($target) && DatabaseTables::unique($target, $key)) {
                $relations[] = [$column, $target, $key];
            }
        }

        return $relations;
    }

    public function references(string $table): array
    {
        return collect(DatabaseTables::referencedBy($table))
            ->map(fn ($reference) => [$reference['table'], $reference['column'], DatabaseTables::unique($reference['table'], $reference['column'])])
            ->all();
    }

    public function scopedByBlog(string $table): bool
    {
        return DatabaseTables::scopedByBlog($table);
    }

    public function display(string $table, string $column, mixed $value): mixed
    {
        return DatabaseTables::display($table, $column, $value);
    }

    public function recordUrl(string $table, mixed $id): ?string
    {
        return DatabaseTables::primaryKey($table) !== null ? DatabaseTables::recordUrl($table, $id) : null;
    }
}
