<?php

namespace App\Support\ListSettings\Definitions;

use App\Enums\WorkStatus;
use App\Models\Blog;
use App\Models\Category;
use App\Services\Terms\CategoryTreeService;
use App\Services\Topics\ArticleTypeMatrixService;
use App\Support\DisplayTime;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\HtmlString;

/**
 * 記事の一覧（投稿一覧 /articles/posts・固定ページ一覧 /articles/pages）の一覧（D-153）。投稿と固定ページで、設定を分ける（PostList・PageList）。
 *
 * 行：選択中のブログの記事（WordPress側で完全に削除されたものは含まない）。並べ替えていないときは、公開日の新しい順（見出しに ↓）。
 * 記事の企画のカテゴリごとの記事種類の表から開いたときの絞り込み（category_id：そのカテゴリと子・孫のカテゴリ、kind：記事種類。D-83-01・D-83-03）は、
 * URL で開けるまま残し、「検索条件」の表に、いつもの条件として出す。
 * 最初の設定（⑦）：ID・タイトル（記事の詳細へのリンク）・ステータス・記事種類・作業状態（記事の管理情報）・編集案（計算した項目：作業中の編集案）・公開日。
 * タイトル・ステータス・作業状態は検索可（以前の絞り込みの欄）
 */
abstract class ArticleList extends ListDefinition
{
    /** @var array{0: Category|null, 1: string|null}|null 記事の企画から開いたときのカテゴリと記事種類 */
    protected ?array $planFilter = null;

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

        [$category, $kind] = $this->planFilter();
        if ($category !== null) {
            // そのカテゴリと子・孫のカテゴリ。投稿はカテゴリのつながりで、固定ページ（ロードマップ）はカテゴリと同じスラッグで（D-83-03）
            $tree = app(CategoryTreeService::class)->tree(Blog::findOrFail($category->blog_id));
            $ids = [$category->id];
            for ($i = 0; $i < count($ids); $i++) {
                array_push($ids, ...$tree->where('parent_id', $ids[$i])->pluck('id')->all());
            }
            $this->type() === 'posts'
                ? $query->whereExists(fn (Builder $q) => $q->from('post_categories')->whereColumn('post_categories.post_id', "{$alias}.id")->whereIn('post_categories.category_id', $ids))
                : $query->whereIn("{$alias}.slug", $tree->whereIn('id', $ids)->pluck('slug')->filter()->values()->all());
        }
        if ($kind !== null) {
            // 記事種類（記事の企画のカテゴリごとの記事種類の表の列のキー：種類・種類:細分類・種類:（細分類なし）・unregistered）
            [$articleType, $subtype] = array_pad(explode(':', $kind, 2), 2, null);
            $column = $this->articleColumn();
            $managements = fn (Builder $q) => $q->from('article_managements as km')->whereColumn("km.{$column}", "{$alias}.id");
            match (true) {
                $articleType === 'unregistered' => $query->whereNotExists(fn (Builder $q) => $managements($q)->whereNotNull('km.article_type')->where('km.article_type', '<>', '')),
                $subtype === ''                 => $query->whereExists(fn (Builder $q) => $managements($q)->where('km.article_type', $articleType)->where(fn (Builder $q) => $q->whereNull('km.article_subtype')->orWhere('km.article_subtype', ''))),
                $subtype !== null               => $query->whereExists(fn (Builder $q) => $managements($q)->where('km.article_type', $articleType)->where('km.article_subtype', $subtype)),
                default                         => $query->whereExists(fn (Builder $q) => $managements($q)->where('km.article_type', $articleType)),
            };
        }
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
            'base.wordpress_date_gmt' => fn ($value) => $value !== null ? DisplayTime::format($value, 'Y-m-d') : null,
        ];
    }

    public function computed(): array
    {
        $column = $this->articleColumn();

        return [
            // 作業中（編集中・確認待ち）の編集案。編集案の画面へのリンク
            'draft' => [
                'name'   => '作業中の編集案',
                'type'   => 'number',
                'sql'    => fn (string $alias) => "(select max(d.id) from article_drafts as d where d.{$column} = {$alias}.id and d.state in ('editing', 'review'))",
                'format' => fn ($value) => $value !== null ? new HtmlString('<a href="' . e(route('drafts.edit', ['id' => $value])) . '">#' . e($value) . '</a>') : null,
            ],
        ];
    }

    public function recordUrl(string $table, mixed $id): ?string
    {
        return $table === $this->type() ? route('articles.show', ['type' => $this->type(), 'id' => $id]) : parent::recordUrl($table, $id);
    }

    /**
     * いつもの条件：記事の企画から開いたときのカテゴリ（子・孫を含む）と記事種類
     */
    public function fixedConditions(): array
    {
        [$category, $kind] = $this->planFilter();
        $conditions = [];
        if ($category !== null) {
            $conditions['カテゴリ'] = $category->name . '（子カテゴリを含む）';
        }
        if ($kind !== null) {
            $blog = Blog::find($this->selectedBlogId());
            $conditions['記事種類'] = $blog !== null ? (app(ArticleTypeMatrixService::class)->columns($blog)[$kind] ?? $kind) : $kind;
        }

        return $conditions;
    }

    public function keepParams(): array
    {
        return ['category_id', 'kind'];
    }

    public function emptyText(): string
    {
        return 'ありません。';
    }
}
