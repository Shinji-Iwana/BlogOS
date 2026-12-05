<?php

namespace App\Support\ListSettings;

use App\Support\ValueLabels;
use App\Support\WordPressDatabaseTables;
use Illuminate\Support\Facades\DB;

/**
 * WordPress の DB のテーブルの構造（一覧の表示項目の設定。D-153-08 の ⑥）。1つの DB（schema）ごとに作る。WordPressDatabaseTables から読む。
 *
 * つながり：WordPress の DB は外部キーを持たないため、つながりの定義（WordPressDatabaseTables::RELATIONS）を使う（詳細のリンク・関連のパネルと同じ）。
 *   1対1：この列が指すテーブル（主キー）
 *   1対多：このテーブルを指している列（指す列が一意のインデックスなら1対1）
 * 値を出さない列（パスワードのハッシュなど）と、行によって値を隠す列（ユーザーのメタ情報の値など）、バイナリの列は、項目に選べない
 */
final class WordPressCatalog implements Catalog
{
    /** @var array<string, mixed> */
    protected array $memo = [];

    public function __construct(protected string $schema, protected WordPressDatabaseTables $tables)
    {
    }

    public function sqlTable(string $table): string
    {
        return "{$this->schema}.{$table}";
    }

    public function label(string $table): string
    {
        return $this->tables->label($this->schema, $table) ?? $table;
    }

    /**
     * 列の型・空になりうるか（列 => [型, 空になりうるか]）
     *
     * @return array<string, array{0: string|null, 1: bool}>
     */
    protected function structure(string $table): array
    {
        return $this->memo['structure'][$table] ??= collect(DB::select(
            'select COLUMN_NAME as name, DATA_TYPE as type, COLUMN_TYPE as full_type, IS_NULLABLE as nullable from information_schema.COLUMNS where TABLE_SCHEMA = ? and TABLE_NAME = ? order by ORDINAL_POSITION',
            [$this->schema, $table],
        ))->mapWithKeys(fn ($column) => [$column->name => [self::type(strtolower($column->type), strtolower($column->full_type)), $column->nullable === 'YES']])->all();
    }

    /**
     * DB の型を、一覧の項目の型にする（バイナリは null。項目にしない）
     */
    public static function type(string $type, string $full): ?string
    {
        return match (true) {
            str_contains($type, 'blob'), str_contains($type, 'binary'), in_array($type, ['bit', 'geometry', 'point'], true) => null,
            $type === 'tinyint' && str_starts_with($full, 'tinyint(1)') => 'bool',
            in_array($type, ['int', 'integer', 'bigint', 'smallint', 'mediumint', 'tinyint', 'decimal', 'float', 'double', 'numeric'], true) => 'number',
            $type === 'date' => 'date',
            in_array($type, ['datetime', 'timestamp'], true) => 'datetime',
            in_array($type, ['varchar', 'char', 'enum', 'set', 'tinytext'], true) => 'text',
            default => 'long',
        };
    }

    public function columns(string $table): array
    {
        $columns = [];
        foreach ($this->structure($table) as $column => [$type]) {
            if ($type !== null && $this->tables->secret($this->schema, $table, $column) === null && ! $this->tables->rowSecret($this->schema, $table, $column)) {
                $columns[$column] = $type;
            }
        }

        return $columns;
    }

    public function nullable(string $table, string $column): bool
    {
        return $this->structure($table)[$column][1] ?? true;
    }

    public function primaryKey(string $table): ?string
    {
        return $this->tables->primaryKey($this->schema, $table);
    }

    public function nameColumn(string $table): ?string
    {
        $column = $this->tables->nameColumn($this->schema, $table);

        return $column !== null && isset($this->columns($table)[$column]) ? $column : null;
    }

    /**
     * 列の日本語名：列の説明（「?」に出す文）の最初の部分。なければ列の名前（WordPress の DB の一覧の見出しは、列の名前のまま）
     */
    public function columnName(string $table, string $column): string
    {
        return ColumnNames::derive($this->tables->describe($this->schema, $table, $column)) ?? $column;
    }

    public function choices(string $table, string $column): array
    {
        $labels = ValueLabels::parse($this->tables->describe($this->schema, $table, $column));
        unset($labels['空']);
        $labels = array_filter($labels, fn ($label, $value) => ! str_ends_with((string) $value, '以上'), ARRAY_FILTER_USE_BOTH);

        return array_map('strval', $labels);
    }

    public function relations(string $table): array
    {
        $relations = [];
        foreach ($this->tables->foreignKeys($this->schema, $table) as $column => $target) {
            if (isset($this->columns($table)[$column]) && ($key = $this->primaryKey($target)) !== null) {
                $relations[] = [$column, $target, $key];
            }
        }

        return $relations;
    }

    public function references(string $table): array
    {
        return collect($this->tables->referencedBy($this->schema, $table))
            ->map(fn ($reference) => [$reference['table'], $reference['column'], $this->unique($reference['table'], $reference['column'])])
            ->all();
    }

    /**
     * 列の値が、テーブルの中で1つの行だけに決まるか（その列だけの一意のインデックスか主キー）
     */
    protected function unique(string $table, string $column): bool
    {
        return $this->memo['unique'][$table][$column] ??= collect(DB::select(
            'select INDEX_NAME as name, count(*) as columns, sum(COLUMN_NAME = ?) as hit from information_schema.STATISTICS where TABLE_SCHEMA = ? and TABLE_NAME = ? and NON_UNIQUE = 0 group by INDEX_NAME',
            [$column, $this->schema, $table],
        ))->contains(fn ($index) => (int) $index->columns === 1 && (int) $index->hit === 1);
    }

    public function scopedByBlog(string $table): bool
    {
        return false;
    }

    public function display(string $table, string $column, mixed $value): mixed
    {
        return $this->tables->display($this->schema, $table, $column, $value);
    }

    public function recordUrl(string $table, mixed $id): ?string
    {
        return $this->primaryKey($table) !== null ? route('database.wordpress-db.show', ['schema' => $this->schema, 'table' => $table, 'id' => $id]) : null;
    }
}
