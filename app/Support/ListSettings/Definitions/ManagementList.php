<?php

namespace App\Support\ListSettings\Definitions;

use App\Enums\WorkStatus;
use App\Models\Blog;
use App\Support\ListSettings\ListDefinition;
use App\Support\QualityProfiles;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * 管理情報一覧（/articles/managements）の一覧（D-185-01。タグ一覧 TagList と同じ形）。
 *
 * 行：選択中のブログの記事の管理情報（article_managements。記事1件につき1行。WordPress で削除された記事の行は除く）。
 * 並べ替えていないときは、更新日時の新しい順（見出しに ↓）。ID から、管理情報詳細（/articles/managements/{id}）を開く。
 * 最初の設定：ID・種類（投稿／固定ページ。検索可）・記事（タイトル。記事の詳細へのリンク。検索可）・記事種類（検索可）・細分類・作業状態（検索可）・メインキーワード（検索可）・更新日時。
 * 管理情報の更新は、詳細の「詳細」パネルの編集のアイコン（ポップアップ）から。
 */
final class ManagementList extends ListDefinition
{
    /** @var array<int, array{0: string, 1: int}>|null 管理情報の ID => [記事の種類（posts|pages）, 記事の ID] */
    protected ?array $articleRefs = null;

    public function key(): string
    {
        return 'managements';
    }

    public function title(): string
    {
        return '管理情報一覧';
    }

    public function table(): string
    {
        return 'article_managements';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'computed.kind', 'label' => '種類', 'search' => true],
            ['key' => 'computed.article', 'label' => '記事', 'search' => true],
            ['key' => 'base.article_type', 'label' => '記事種類', 'search' => true],
            ['key' => 'base.article_subtype', 'label' => '細分類'],
            ['key' => 'base.work_status', 'label' => '作業状態', 'search' => true],
            ['key' => 'computed.main_keyword', 'label' => 'メインキーワード', 'search' => true],
            ['key' => 'base.updated_at', 'label' => '更新日時'],
        ];
    }

    /**
     * 行：選択中のブログの管理情報（WordPress で削除された記事の行は除く。投稿一覧・固定ページ一覧と同じ）
     */
    public function scope(Builder $query, string $alias): void
    {
        $this->scopeSelectedBlog($query, $alias);
        $query->whereNotExists(fn (Builder $q) => $q->from('posts')->whereColumn('posts.id', "{$alias}.post_id")->whereNotNull('posts.wordpress_deleted_at'))
            ->whereNotExists(fn (Builder $q) => $q->from('pages')->whereColumn('pages.id', "{$alias}.page_id")->whereNotNull('pages.wordpress_deleted_at'));
    }

    public function defaultSort(): ?array
    {
        return ['base.updated_at', 'desc'];
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderByDesc("{$alias}.updated_at")->orderByDesc("{$alias}.id");
    }

    /**
     * 作業状態は日本語の名前。記事種類・細分類は、ブログ別の定義（resources/quality）があれば、その名前（D-08-02）
     */
    public function choices(): array
    {
        $types = QualityProfiles::articleTypes(Blog::find($this->selectedBlogId())?->quality_profile);

        return array_filter([
            'base.work_status'     => self::enumChoices(WorkStatus::class),
            'base.article_type'    => $types['types'],
            'base.article_subtype' => $types['subtypes'],
        ]);
    }

    public function computed(): array
    {
        return [
            // 種類：投稿か固定ページか
            'kind' => [
                'name'    => '記事の種類',
                'type'    => 'text',
                'sql'     => fn (string $alias) => "(case when {$alias}.post_id is not null then 'posts' else 'pages' end)",
                'choices' => ['posts' => '投稿', 'pages' => '固定ページ'],
            ],
            // 記事：記事のタイトル。記事の詳細（投稿詳細・固定ページ詳細）へのリンク
            'article' => [
                'name'   => '記事のタイトル',
                'type'   => 'text',
                'sql'    => fn (string $alias) => "coalesce((select p.title_raw from posts as p where p.id = {$alias}.post_id), (select g.title_raw from pages as g where g.id = {$alias}.page_id))",
                'format' => fn ($value, $row) => $this->articleLink($value, $row->__id ?? null),
            ],
            // メインキーワード（記事のキーワードのうち、メインのもの）
            'main_keyword' => [
                'name' => 'メインキーワード',
                'type' => 'text',
                'sql'  => fn (string $alias) => "coalesce((select k.keyword from article_keywords as k where k.post_id = {$alias}.post_id and k.keyword_type = 'main' limit 1), (select k.keyword from article_keywords as k where k.page_id = {$alias}.page_id and k.keyword_type = 'main' limit 1))",
            ],
        ];
    }

    /**
     * 履歴パネルの元の行は、記事のタイトル（管理情報には名前の列がないため。投稿と固定ページで列を分ける。D-185-02）
     */
    public function historyNameItems(): ?array
    {
        return [
            ['key' => 'article_management_id/post_id.title_raw', 'label' => '投稿'],
            ['key' => 'article_management_id/page_id.title_raw', 'label' => '固定ページ'],
        ];
    }

    /**
     * 管理情報は、管理情報詳細を開く。記事は、記事の詳細。ほかのテーブルは、DB確認の画面の詳細
     */
    public function recordUrl(string $table, mixed $id): ?string
    {
        return match ($table) {
            'article_managements' => route('managements.show', ['id' => $id]),
            'posts', 'pages'      => route('articles.show', ['type' => $table, 'id' => $id]),
            default               => parent::recordUrl($table, $id),
        };
    }

    public function emptyText(): string
    {
        return '条件に合う管理情報がありません。';
    }

    /**
     * 記事のタイトルを、記事の詳細へのリンクにする（タイトルがなければ「（タイトルなし）」）
     */
    protected function articleLink(mixed $title, mixed $managementId): ?HtmlString
    {
        $this->articleRefs ??= DB::table('article_managements')->where('blog_id', $this->selectedBlogId())->get(['id', 'post_id', 'page_id'])
            ->mapWithKeys(fn ($row) => [$row->id => $row->post_id !== null ? ['posts', (int) $row->post_id] : ['pages', (int) $row->page_id]])->all();
        $ref = $this->articleRefs[(int) $managementId] ?? null;
        if ($ref === null) {
            return null;
        }
        $text = (string) $title !== '' ? (string) $title : '（タイトルなし）';

        return new HtmlString('<a href="' . e(route('articles.show', ['type' => $ref[0], 'id' => $ref[1]])) . '">' . e($text) . '</a>');
    }
}
