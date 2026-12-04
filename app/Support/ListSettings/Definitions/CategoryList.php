<?php

namespace App\Support\ListSettings\Definitions;

use App\Repositories\BlogRepository;
use App\Services\Terms\CategoryTreeService;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;

/**
 * カテゴリ一覧（/categories）の一覧（D-153）。
 *
 * 行：選択中のブログのカテゴリ（WordPress で削除されたものを除く）。並べ替えていないときは、親子の順（親 → 子・孫。兄弟は名前の順。D-143-04）。
 * 名前の字下げはなくし、親カテゴリの名前を別の列で出す（B）。
 * 最初の設定（⑦）：ID・親カテゴリ（検索可。選択のポップアップ）・名前（検索可）・スラッグ・記事（計算した項目「記事の数」）
 */
final class CategoryList extends ListDefinition
{
    public function __construct(
        protected BlogRepository $blogs,
        protected CategoryTreeService $tree,
    ) {
    }

    public function key(): string
    {
        return 'categories';
    }

    public function title(): string
    {
        return 'カテゴリ一覧';
    }

    public function table(): string
    {
        return 'categories';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.id'],
            ['key' => 'parent_id.name', 'label' => '親カテゴリ', 'search' => true],
            ['key' => 'base.name', 'search' => true],
            ['key' => 'base.slug'],
            ['key' => 'computed.posts', 'label' => '記事'],
        ];
    }

    public function scope(Builder $query, string $alias): void
    {
        $query->where("{$alias}.blog_id", $this->blogs->findSelected()?->id)->whereNull("{$alias}.wordpress_deleted_at");
    }

    /**
     * 親子の順（カテゴリ一覧の今の並び。CategoryTreeService::tree と同じ）
     */
    public function defaultOrder(Builder $query, string $alias): void
    {
        $blog = $this->blogs->findSelected();
        $ids = $blog !== null ? $this->tree->tree($blog)->pluck('id')->map(fn ($id) => (int) $id)->all() : [];
        if ($ids !== []) {
            $query->orderByRaw("field({$alias}.id, " . implode(',', $ids) . ')');
        }
        $query->orderBy("{$alias}.id");
    }

    public function computed(): array
    {
        return [
            // 記事の数：このカテゴリが付いた投稿（WordPress で削除されたものを除く。カテゴリ詳細の関連記事と同じ。D-145-02）
            'posts' => [
                'name' => '記事の数',
                'type' => 'number',
                'sql'  => fn (string $alias) => "(select count(*) from post_categories as pc join posts as p on p.id = pc.post_id where pc.category_id = {$alias}.id and p.wordpress_deleted_at is null)",
            ],
        ];
    }

    /**
     * 記事の数は計算した項目で出すため、投稿とカテゴリのつながり（WordPress で削除された記事も数える）は出さない
     */
    public function hiddenSources(): array
    {
        return ['post_categories@category_id'];
    }

    public function sourceLabels(): array
    {
        return [
            'parent_id'            => '親カテゴリ',
            'categories@parent_id' => '子カテゴリ',
        ];
    }

    /**
     * カテゴリは、カテゴリの詳細（/categories/{id}）を開く。ほかのテーブルは、DB確認の画面の詳細
     */
    public function recordUrl(string $table, mixed $id): ?string
    {
        return $table === 'categories' ? route('categories.show', ['id' => $id]) : parent::recordUrl($table, $id);
    }

    public function emptyText(): string
    {
        return '条件に合うカテゴリがありません（同期すると取り込みます）。';
    }
}
