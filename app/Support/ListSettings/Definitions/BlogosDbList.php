<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\Blog;
use App\Repositories\BlogRepository;
use App\Support\DatabaseTables;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * BlogOS の DB のテーブルの一覧（/database/blogos-db/{テーブル}。DB確認の画面）の一覧（D-153）。設定はテーブルごと（D-153-08）。
 *
 * 行：blog_id があるテーブルは、選択中のブログの行と、どのブログにも属さない行（ブログの情報のテーブルは全て。D-80-06）。ほかの画面と同じく、「検索条件」の表には出さない。
 * 関連のパネルからの絞り込み（column=value。外部キーの列だけ）は、URL で開けるまま残し、最初の条件として、その列の項目の条件にする
 * （つながる先の名前の項目（選択のポップアップ）か、その列。条件パネルの欄を選んだ状態にし、「検索条件」の表に項目の名前と値を出す。D-153-16）。
 * column=value で開いたときは、ブログでは絞らない（つながる行を全て出すため）。
 * ほかの一覧の DB のアイコンから開いたときは、その一覧の条件を、この一覧の同じ項目の条件（f）として受け取る（ListTable::carryUrl）。
 * 並べ替えていないときは、主キーの降順（新しい順）。カテゴリは、カテゴリ一覧と同じ親子の順（D-147-02）。
 * 最初の設定（⑦）：今の一覧の列（見出しは列名のまま）。今の文字の絞り込みの対象の列は、検索可（「含む」）。
 * 名前を出していた列（LIST_NAMES）は、つながる先のテーブルの名前の項目、つながる先を選ぶ欄で絞っていた列（SELECT_FILTERS）は、検索可（選択のポップアップ）
 */
final class BlogosDbList extends ListDefinition
{
    /** @var array{0: string|null, 1: string|null}|null 関連のパネルからの絞り込み（列, 値） */
    protected ?array $columnFilter = null;

    protected ?Blog $blog = null;

    protected bool $blogLoaded = false;

    public function __construct(protected string $table)
    {
    }

    public function key(): string
    {
        return 'database.blogos-db.' . $this->table;
    }

    public function title(): string
    {
        $label = DatabaseTables::label($this->table);

        return ($label !== null ? "{$label}（{$this->table}）" : $this->table) . '一覧';
    }

    public function table(): string
    {
        return $this->table;
    }

    public function defaults(): array
    {
        $search = DatabaseTables::searchColumns($this->table);
        $names = DatabaseTables::listNameColumns($this->table);
        $select = DatabaseTables::selectFilterColumn($this->table);
        $foreign = DatabaseTables::foreignKeys($this->table);

        $defaults = [];
        foreach (DatabaseTables::listColumns($this->table) as $column) {
            $target = $foreign[$column] ?? null;
            $nameColumn = $target !== null ? DatabaseTables::nameColumn($target) : null;
            // 名前を出していた列・選ぶ欄で絞っていた列は、つながる先の名前の項目（選択のポップアップで絞る）
            if ($nameColumn !== null && (in_array($column, $names, true) || $column === $select)) {
                $defaults[] = ['key' => "{$column}.{$nameColumn}", 'label' => $column, 'search' => $column === $select];

                continue;
            }
            $defaults[] = ['key' => "base.{$column}", 'label' => $column, 'search' => in_array($column, $search, true)];
        }

        return $defaults;
    }

    /**
     * 関連のパネルからの絞り込み（[列, 値]。外部キーの列で、値が空でないときだけ）
     *
     * @return array{0: string|null, 1: string|null}
     */
    protected function columnFilter(): array
    {
        if ($this->columnFilter === null) {
            $column = (string) $this->request()->query('column', '');
            $value = (string) $this->request()->query('value', '');
            $this->columnFilter = array_key_exists($column, DatabaseTables::foreignKeys($this->table)) && $value !== '' ? [$column, $value] : [null, null];
        }

        return $this->columnFilter;
    }

    protected function blog(): ?Blog
    {
        if (! $this->blogLoaded) {
            $this->blog = app(BlogRepository::class)->findSelected();
            $this->blogLoaded = true;
        }

        return $this->blog;
    }

    /**
     * 選択中のブログで絞るか（関連のパネルから開いたときは、つながる行を全て出すため絞らない）
     */
    public function scoped(): bool
    {
        return $this->columnFilter()[0] === null && DatabaseTables::scopedByBlog($this->table);
    }

    public function scope(Builder $query, string $alias): void
    {
        if ($this->scoped()) {
            $blog = $this->blog();
            $query->where(fn (Builder $query) => $query->whereNull("{$alias}.blog_id")->when($blog, fn (Builder $query) => $query->orWhere("{$alias}.blog_id", $blog->id)));
        }
    }

    /**
     * 最初の条件：関連のパネルからの column=value を、その列の項目の条件にする。
     * つながる先の主キーを指す列で、つながる先に名前の項目があれば、その名前の項目（選択のポップアップ。値はつながる先の行）、なければ、その列（数は範囲、文字は「含む」）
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

    /**
     * 並べ替えていないときの並び：カテゴリは親子の順（カテゴリ一覧と同じ。D-147-02）、ほかは主キーの降順
     */
    public function defaultOrder(Builder $query, string $alias): void
    {
        $key = DatabaseTables::primaryKey($this->table);
        $treeColumn = DatabaseTables::treeOrderColumn($this->table);
        if ($treeColumn !== null && $key !== null) {
            $rows = DB::table($this->table . ' as ' . $alias)->tap(fn (Builder $rows) => $this->scope($rows, $alias))
                ->orderBy("{$alias}.{$treeColumn}")->orderBy("{$alias}.{$key}")->get(["{$alias}.*"]);
            $ids = array_map(fn ($row) => (int) $row->{$key}, DatabaseTables::treeOrder($this->table, $rows)[0]);
            if ($ids !== []) {
                $query->orderByRaw("field({$alias}.{$key}, " . implode(',', $ids) . ')');
            }
            $query->orderBy("{$alias}.{$key}");

            return;
        }

        parent::defaultOrder($query, $alias);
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
