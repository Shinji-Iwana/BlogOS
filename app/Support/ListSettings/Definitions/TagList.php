<?php

namespace App\Support\ListSettings\Definitions;

use App\Repositories\BlogRepository;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;

/**
 * タグ一覧（/tags）の一覧（D-161-01。カテゴリ一覧 CategoryList と同じ形）。
 *
 * 行：選択中のブログのタグ（WordPress で削除されたものを除く）。並べ替えていないときは、名前の順（タグには親子がない）。
 * 最初の設定：ID・名前（検索可）・スラッグ・記事（計算した項目「記事の数」）
 */
final class TagList extends ListDefinition
{
    public function __construct(
        protected BlogRepository $blogs,
    ) {
    }

    public function key(): string
    {
        return 'tags';
    }

    public function title(): string
    {
        return 'タグ一覧';
    }

    public function table(): string
    {
        return 'tags';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.id'],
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
     * 名前の順（同じ名前は ID の順）
     */
    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderBy("{$alias}.name")->orderBy("{$alias}.id");
    }

    public function computed(): array
    {
        return [
            // 記事の数：このタグが付いた投稿（WordPress で削除されたものを除く。タグ詳細の関連記事と同じ）
            'posts' => [
                'name' => '記事の数',
                'type' => 'number',
                'sql'  => fn (string $alias) => "(select count(*) from post_tags as pt join posts as p on p.id = pt.post_id where pt.tag_id = {$alias}.id and p.wordpress_deleted_at is null)",
            ],
        ];
    }

    /**
     * 記事の数は計算した項目で出すため、投稿とタグのつながり（WordPress で削除された記事も数える）は出さない
     */
    public function hiddenSources(): array
    {
        return ['post_tags@tag_id'];
    }

    /**
     * タグは、タグの詳細（/tags/{id}）を開く。ほかのテーブルは、DB確認の画面の詳細
     */
    public function recordUrl(string $table, mixed $id): ?string
    {
        return $table === 'tags' ? route('tags.show', ['id' => $id]) : parent::recordUrl($table, $id);
    }

    public function emptyText(): string
    {
        return '条件に合うタグがありません（同期すると取り込みます）。';
    }
}
