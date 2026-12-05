<?php

namespace App\Support\ListSettings\Definitions;

use App\Support\ListSettings\Catalog;
use App\Support\ListSettings\ListDefinition;
use App\Support\ListSettings\WordPressCatalog;
use App\Support\WordPressDatabaseTables;

/**
 * WordPress の DB のテーブルの一覧（/database/wordpress-db/{DB}/{テーブル}。DB確認の画面）の一覧（D-153）。設定は DB・テーブルごと（D-153-08）。
 *
 * 読むだけ（select だけ）。1対1・1対多のテーブルは、つながりの定義（WordPressDatabaseTables::RELATIONS）から出す（⑥）。
 * 関連のパネルからの絞り込み（column=value。つながりを決めた列だけ）は、URL で開けるまま残し、最初の条件として、その列の項目の条件にする
 * （つながる先の名前の項目か、その列。条件パネルの欄を選んだ状態にし、「検索条件」の表に項目の名前と値を出す。D-153-16）。
 * 並べ替えていないときは、主キーの降順（新しい順）。
 * 最初の設定（⑦）：今の一覧の列（見出しは列名のまま）。今の文字の絞り込みの対象の列は、検索可（「含む」）
 */
final class WordPressDbList extends ListDefinition
{
    protected ?WordPressCatalog $catalog = null;

    /** @var array{0: string|null, 1: string|null}|null */
    protected ?array $columnFilter = null;

    public function __construct(protected string $schema, protected string $table)
    {
    }

    protected function tables(): WordPressDatabaseTables
    {
        return app(WordPressDatabaseTables::class);
    }

    public function catalog(): Catalog
    {
        return $this->catalog ??= new WordPressCatalog($this->schema, $this->tables());
    }

    public function key(): string
    {
        return "database.wordpress-db.{$this->schema}.{$this->table}";
    }

    public function title(): string
    {
        $label = $this->tables()->label($this->schema, $this->table);

        return ($label !== null ? "{$label}（{$this->table}）" : $this->table) . '一覧';
    }

    public function table(): string
    {
        return $this->table;
    }

    public function defaults(): array
    {
        $columns = $this->catalog()->columns($this->table);
        $search = $this->tables()->searchColumns($this->schema, $this->table);

        $defaults = [];
        foreach ($this->tables()->listColumns($this->schema, $this->table) as $column) {
            if (isset($columns[$column])) {
                $defaults[] = ['key' => "base.{$column}", 'label' => $column, 'search' => in_array($column, $search, true)];
            }
        }

        return $defaults;
    }

    /**
     * 関連のパネルからの絞り込み（[列, 値]。つながりを決めた列だけ）
     *
     * @return array{0: string|null, 1: string|null}
     */
    protected function columnFilter(): array
    {
        if ($this->columnFilter === null) {
            $column = (string) $this->request()->query('column', '');
            $this->columnFilter = array_key_exists($column, $this->tables()->foreignKeys($this->schema, $this->table)) ? [$column, (string) $this->request()->query('value', '')] : [null, null];
        }

        return $this->columnFilter;
    }

    /**
     * 最初の条件：関連のパネルからの column=value を、その列の項目の条件にする（BlogosDbList と同じ）
     */
    public function presetFilters(): array
    {
        [$column, $value] = $this->columnFilter();
        if ($column === null) {
            return [];
        }
        $catalog = $this->catalog();
        foreach ($catalog->relations($this->table) as [$relationColumn, $target, $key]) {
            if ($relationColumn === $column && $key === $catalog->primaryKey($target) && ($name = $catalog->nameColumn($target)) !== null) {
                return ["{$column}.{$name}" => [$value]];
            }
        }

        // つながる先を選べない列は、その列の条件（決まった値は選ぶ欄、数は範囲、文字は「含む」）
        return ["base.{$column}" => match (true) {
            $catalog->choices($this->table, $column) !== []                  => [$value],
            ($catalog->columns($this->table)[$column] ?? null) === 'number' => ['from' => $value, 'to' => $value],
            default                                                          => $value,
        }];
    }

    public function keepParams(): array
    {
        return ['column', 'value'];
    }

    public function emptyText(): string
    {
        return 'ありません。';
    }
}
