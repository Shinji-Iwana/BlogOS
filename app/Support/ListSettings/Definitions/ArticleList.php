<?php

namespace App\Support\ListSettings\Definitions;

use App\Enums\WorkStatus;
use App\Models\Blog;
use App\Models\Category;
use App\Services\Terms\CategoryTreeService;
use App\Support\DisplayTime;
use App\Support\ListSettings\ListTable;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\HtmlString;

/**
 * 記事の一覧（投稿一覧 /articles/posts・固定ページ一覧 /articles/pages）の一覧（D-153）。投稿と固定ページで、設定を分ける（PostList・PageList）。
 *
 * 行：選択中のブログの記事（WordPress側で完全に削除されたものは含まない）。並べ替えていないときは、公開日の新しい順（見出しに ↓）。
 * 記事の企画のカテゴリごとの記事種類の表から開いたときの絞り込み（category_id：そのカテゴリと子・孫のカテゴリ、kind：記事種類。D-83-01・D-83-03）は、
 * URL で開けるまま残し、最初の条件として、項目の条件にする（カテゴリ（計算した項目）・記事種類・細分類。「検索条件」の表に項目の名前と値を出す。D-153-16）。
 * 最初の設定（⑦）：ID・タイトル（記事の詳細へのリンク）・ステータス・記事種類・作業状態（記事の管理情報）・編集案（計算した項目：作業中の編集案）・公開日。
 * タイトル・ステータス・作業状態は検索可（以前の絞り込みの欄）
 */
abstract class ArticleList extends ListDefinition
{
    /** @var array{0: Category|null, 1: string|null}|null 記事の企画から開いたときのカテゴリと記事種類 */
    protected ?array $planFilter = null;

    /** @var array<string, string>|null カテゴリの選択肢（ID => 名前。子カテゴリは「名前（親の名前）」） */
    protected ?array $categoryChoices = null;

    /**
     * posts か pages
     */
    abstract protected function type(): string;

    /**
     * 記事を指す列（記事の管理情報・編集案の post_id・page_id）
     */
    protected function articleColumn(): string
    {
        return $this->type() === 'posts' ? 'post_id' : 'page_id';
    }

    /**
     * 記事の管理情報（1対1）のテーブルのキー
     */
    protected function management(): string
    {
        return 'article_managements@' . $this->articleColumn();
    }

    public function key(): string
    {
        return 'articles-' . $this->type();
    }

    public function title(): string
    {
        return ($this->type() === 'posts' ? '投稿' : '固定ページ') . '一覧';
    }

    public function table(): string
    {
        return $this->type();
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.title_raw', 'label' => 'タイトル', 'search' => true],
            ['key' => 'base.status', 'label' => 'ステータス', 'search' => true],
            ['key' => $this->management() . '.article_type', 'label' => '記事種類'],
            ['key' => $this->management() . '.work_status', 'label' => '作業状態', 'search' => true],
            ['key' => 'computed.draft', 'label' => '編集案'],
            ['key' => 'base.wordpress_date_gmt', 'label' => '公開日'],
        ];
    }

    /**
     * 記事の企画から開いたときのカテゴリと記事種類（URL の category_id・kind）
     *
     * @return array{0: Category|null, 1: string|null}
     */
    protected function planFilter(): array
    {
        if ($this->planFilter === null) {
            $categoryId = (int) $this->request()->query('category_id', 0);
            $kind = $this->request()->query('kind');
            $this->planFilter = [
                $categoryId > 0 ? Category::where('blog_id', $this->selectedBlogId())->find($categoryId) : null,
                is_string($kind) && $kind !== '' ? $kind : null,
            ];
        }

        return $this->planFilter;
    }

    public function scope(Builder $query, string $alias): void
    {
        $this->scopeSelectedBlog($query, $alias);
        $query->whereNull("{$alias}.wordpress_deleted_at");
    }

    /**
     * 最初の条件：記事の企画から開いたときのカテゴリ（子・孫を含む）と記事種類（種類・種類:細分類・種類:（細分類なし）・unregistered）
     */
    public function presetFilters(): array
    {
        [$category, $kind] = $this->planFilter();
        $presets = [];
        if ($category !== null) {
            $tree = app(CategoryTreeService::class)->tree(Blog::findOrFail($category->blog_id));
            $ids = [$category->id];
            for ($i = 0; $i < count($ids); $i++) {
                array_push($ids, ...$tree->where('parent_id', $ids[$i])->pluck('id')->all());
            }
            $presets['computed.categories'] = array_map('strval', $ids);
        }
        if ($kind !== null) {
            [$articleType, $subtype] = array_pad(explode(':', $kind, 2), 2, null);
            $management = $this->management();
            if ($articleType === 'unregistered') {
                $presets["{$management}.article_type"] = [ListTable::NULL];
            } else {
                $presets["{$management}.article_type"] = [$articleType];
                if ($subtype !== null) {
                    $presets["{$management}.article_subtype"] = [$subtype !== '' ? $subtype : ListTable::NULL];
                }
            }
        }

        return $presets;
    }

    public function defaultSort(): ?array
    {
        return ['base.wordpress_date_gmt', 'desc'];
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderByDesc("{$alias}.wordpress_date_gmt")->orderByDesc("{$alias}.id");
    }

    public function choices(): array
    {
        return [
            $this->management() . '.work_status' => self::enumChoices(WorkStatus::class),
        ];
    }

    public function formats(): array
    {
        $type = $this->type();

        return [
            // タイトルは、記事の詳細へのリンク（タイトルがなければ「（タイトルなし）」）
            'base.title_raw' => fn ($value, $row) => isset($row->__id)
                ? new HtmlString('<a href="' . e(route('articles.show', ['type' => $type, 'id' => $row->__id])) . '">' . e((string) $value !== '' ? (string) $value : '（タイトルなし）') . '</a>')
                : null,
            // 作業状態がない（記事の管理情報がない）記事は「未着手」（以前の画面と同じ）
            $this->management() . '.work_status' => fn ($value) => WorkStatus::tryFrom((string) $value)?->label() ?? '未着手',
            'base.wordpress_date_gmt' => fn ($value) => $value !== null ? DisplayTime::format($value, DisplayTime::DATE) : null,
        ];
    }

    public function computed(): array
    {
        $column = $this->articleColumn();

        $categories = $this->type() === 'posts'
            // 投稿のカテゴリ（投稿とカテゴリのつながり）
            ? [
                'name'    => 'カテゴリ',
                'type'    => 'text',
                'sql'     => fn (string $alias) => "(select group_concat(c.name order by c.name separator ' / ') from post_categories as pc join categories as c on c.id = pc.category_id where pc.post_id = {$alias}.id)",
                'filter'  => 'choice',
                'choices' => $this->categoryChoices(),
                'where'   => fn (Builder $query, string $alias, array $filter) => $this->whereCategories($query, $filter['values'],
                    fn (Builder $q, array $ids) => $q->from('post_categories')->whereColumn('post_categories.post_id', "{$alias}.id")->whereIn('post_categories.category_id', $ids)),
            ]
            // 固定ページ（ロードマップ）は、カテゴリと同じスラッグで結び付ける（D-83-03）
            : [
                'name'    => 'カテゴリ（スラッグが同じ）',
                'type'    => 'text',
                'sql'     => fn (string $alias) => "(select min(c.name) from categories as c where c.blog_id = {$alias}.blog_id and c.slug = {$alias}.slug)",
                'filter'  => 'choice',
                'choices' => $this->categoryChoices(),
                'where'   => fn (Builder $query, string $alias, array $filter) => $this->whereCategories($query, $filter['values'],
                    fn (Builder $q, array $ids) => $q->from('categories')->whereColumn('categories.blog_id', "{$alias}.blog_id")->whereColumn('categories.slug', "{$alias}.slug")->whereIn('categories.id', $ids)),
            ];

        return [
            'categories' => $categories,
            // 作業中（編集中・確認待ち）の編集案。編集案の画面へのリンク
            'draft' => [
                'name'   => '作業中の編集案',
                'type'   => 'number',
                'sql'    => fn (string $alias) => "(select max(d.id) from article_drafts as d where d.{$column} = {$alias}.id and d.state in ('editing', 'review'))",
                'format' => fn ($value) => $value !== null ? new HtmlString('<a href="' . e(route('drafts.edit', ['id' => $value])) . '">#' . e($value) . '</a>') : null,
            ],
        ];
    }

    /**
     * カテゴリの選択肢（選択中のブログのカテゴリ。カテゴリ一覧と同じ親子の順。子カテゴリは「名前（親の名前）」）
     *
     * @return array<string, string>
     */
    protected function categoryChoices(): array
    {
        if ($this->categoryChoices === null) {
            $blog = Blog::find($this->selectedBlogId());
            $tree = $blog !== null ? app(CategoryTreeService::class)->tree($blog) : collect();
            $names = $tree->pluck('name', 'id');
            $this->categoryChoices = $tree->mapWithKeys(fn ($category) => [(string) $category->id => $category->name . ($category->parent_id !== null && isset($names[$category->parent_id]) ? '（' . $names[$category->parent_id] . '）' : '')])->all();
        }

        return $this->categoryChoices;
    }

    /**
     * カテゴリの条件：選んだカテゴリのどれかにつながる記事（「（空）」はカテゴリのない記事）
     *
     * @param  list<string>  $values
     */
    protected function whereCategories(Builder $query, array $values, \Closure $exists): void
    {
        $ids = array_values(array_diff($values, [ListTable::NULL]));
        $null = in_array(ListTable::NULL, $values, true);
        $query->where(function (Builder $query) use ($ids, $null, $exists) {
            if ($ids !== []) {
                $query->whereExists(fn (Builder $q) => $exists($q, $ids));
            }
            if ($null) {
                $query->orWhereNotExists(fn (Builder $q) => $exists($q, array_keys($this->categoryChoices()) ?: [0]));
            }
        });
    }

    public function recordUrl(string $table, mixed $id): ?string
    {
        return $table === $this->type() ? route('articles.show', ['type' => $this->type(), 'id' => $id]) : parent::recordUrl($table, $id);
    }

    public function emptyText(): string
    {
        return 'ありません。';
    }
}
