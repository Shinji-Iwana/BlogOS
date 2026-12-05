<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\Blog;
use App\Repositories\BlogRepository;
use App\Support\DatabaseTables;
use App\Support\ListSettings\BlogosCatalog;
use App\Support\ListSettings\ListDefinition;
use App\Support\ListSettings\ListDefinitions;
use App\Support\ListSettings\ListTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * BlogOS の DB のテーブルの一覧（/database/blogos-db/{テーブル}。DB確認の画面）の一覧（D-153）。設定はテーブルごと（D-153-08）。
 *
 * 行：blog_id があるテーブルは、選択中のブログの行と、どのブログにも属さない行（ブログの情報のテーブルは全て。D-80-06）。
 * 関連のパネルからの絞り込み（column=value。外部キーの列だけ）と、指定した行と子・孫（branch。親子をたどる列のあるテーブルだけ。D-146-01）は、
 * URL で開けるまま残し、いつもの条件として「検索条件」の表に出す（この2つで開いたときは、ブログでは絞らない。column のときだけ）。
 * ほかの一覧の DB のアイコンから開いたとき（src・src_q。D-153-12）は、その一覧の検索条件に合う行（変更履歴のテーブルなら、その行の履歴）だけを出し、
 * その一覧の「検索条件」を、この一覧の「検索条件」の表に出す。
 * 並べ替えていないときは、主キーの降順（新しい順）。カテゴリは、カテゴリ一覧と同じ親子の順（D-147-02）。
 * 最初の設定（⑦）：今の一覧の列（見出しは列名のまま）。今の文字の絞り込みの対象の列は、検索可（「含む」）。
 * 名前を出していた列（LIST_NAMES）は、つながる先のテーブルの名前の項目、つながる先を選ぶ欄で絞っていた列（SELECT_FILTERS）は、検索可（選択のポップアップ）
 */
final class BlogosDbList extends ListDefinition
{
    /** @var array{0: string|null, 1: string|null}|null 関連のパネルからの絞り込み（列, 値） */
    protected ?array $columnFilter = null;

    /** @var list<int|string>|null 指定した行と子・孫の主キー */
    protected ?array $branchIds = null;

    protected ?Blog $blog = null;

    protected bool $blogLoaded = false;

    /** @var array{0: ListTable, 1: string, 2: bool}|false|null 引き継いだ元の一覧（元の一覧, 絞る列, 変更履歴のテーブルか） */
    protected array|false|null $source = null;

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

    // ------------------------------------------------------------------
    // URL の絞り込み（関連のパネル・カテゴリの子・孫）
    // ------------------------------------------------------------------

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

    /**
     * 指定した行と子・孫の主キー（branch がないか、行がなければ []）
     *
     * @return list<int|string>
     */
    protected function branchIds(): array
    {
        if ($this->branchIds === null) {
            $branch = (string) $this->request()->query('branch', '');
            $this->branchIds = $branch !== '' && DatabaseTables::treeColumn($this->table) !== null ? DatabaseTables::branchIds($this->table, $branch) : [];
        }

        return $this->branchIds;
    }

    /**
     * 条件を引き継いだ元の一覧（src：元の一覧のキー、src_q：元の一覧の URL の引数）。
     * 元の一覧のテーブルがこのテーブルなら主キーで、このテーブルが元の一覧の変更履歴のテーブルなら履歴の元を指す列で絞る。どちらでもなければ使わない
     *
     * @return array{0: ListTable, 1: string, 2: bool}|null
     */
    protected function source(): ?array
    {
        if ($this->source === null) {
            $this->source = false;
            $key = $this->request()->query('src');
            $query = $this->request()->query('src_q', []);
            $definition = is_string($key) && $key !== '' ? ListDefinitions::find($key) : null;
            if ($definition !== null && $definition->catalog() instanceof BlogosCatalog && DatabaseTables::primaryKey($definition->table()) !== null) {
                $history = $definition->history();
                $column = match (true) {
                    $definition->table() === $this->table             => DatabaseTables::primaryKey($this->table),
                    $history !== null && $history[0] === $this->table => $history[1],
                    default                                           => null,
                };
                if ($column !== null) {
                    $this->source = [new ListTable($definition, Request::create('/', 'GET', is_array($query) ? $query : [])), $column, $definition->table() !== $this->table];
                }
            }
        }

        return $this->source ?: null;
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
        [$column, $value] = $this->columnFilter();
        if ($column !== null) {
            $query->where("{$alias}.{$column}", $value);
        }
        if ($this->scoped()) {
            $blog = $this->blog();
            $query->where(fn (Builder $query) => $query->whereNull("{$alias}.blog_id")->when($blog, fn (Builder $query) => $query->orWhere("{$alias}.blog_id", $blog->id)));
        }
        if (($ids = $this->branchIds()) !== []) {
            $query->whereIn("{$alias}." . DatabaseTables::primaryKey($this->table), $ids);
        }
        if (($source = $this->source()) !== null) {
            $query->whereIn("{$alias}.{$source[1]}", $source[0]->idQuery());
        }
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

    /**
     * いつもの条件：選択中のブログで絞ること・関連のパネルからの絞り込み・指定した行と子・孫（D-146-01・D-147-01・D-148-05）
     */
    public function fixedConditions(): array
    {
        $conditions = [];
        // 引き継いだ元の一覧：どの一覧の条件かと、その一覧の「検索条件」（選択中のブログなどは、元の一覧の条件に含まれる）
        $source = $this->source();
        if ($source !== null) {
            $conditions['対象'] = $source[0]->definition->title() . 'の検索条件に合う行' . ($source[2] ? 'の変更履歴' : '');
            foreach ($source[0]->conditions() as $name => $value) {
                $conditions[$name] ??= $value;
            }
        } elseif ($this->scoped()) {
            $blog = $this->blog();
            $conditions['blog_id'] = ($blog ? $blog->id . '（' . $blog->display_name . '）の行と、' : '') . 'どのブログにも属さない行';
        } elseif ($this->columnFilter()[0] === null) {
            // ブログで絞らない一覧は、どの行を出しているかを補足する（D-80-06）
            $conditions['blog_id'] = DatabaseTables::hasColumn($this->table, 'blog_id')
                ? 'ブログの情報のテーブルのため、全てのブログの行'
                : 'ブログの列（blog_id）を持たないテーブルのため、全ての行';
        }
        [$column, $value] = $this->columnFilter();
        if ($column !== null) {
            $conditions[$column] = DatabaseTables::idWithName(DatabaseTables::foreignKeys($this->table)[$column], $value);
        }
        if (($ids = $this->branchIds()) !== []) {
            $key = DatabaseTables::primaryKey($this->table);
            $conditions[$key] = DatabaseTables::idWithName($this->table, $ids[0]) . 'と、その子・孫（' . DatabaseTables::treeColumn($this->table) . ' でたどる）';
        }

        return $conditions;
    }

    public function keepParams(): array
    {
        return ['column', 'value', 'branch', 'src', 'src_q'];
    }

    public function emptyText(): string
    {
        return 'ありません。';
    }
}
