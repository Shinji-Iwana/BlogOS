<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\Page;
use App\Models\Post;
use App\Support\ListSettings\ListDefinition;
use App\Support\ListSettings\ListTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * 投稿詳細・固定ページ詳細（/articles/{type}/{id}）の中のパネルの一覧の土台（D-193-01）。
 *
 * 行：選択中のブログの、開いている記事の行（記事を指す列は、投稿は post_id、固定ページは page_id）。
 * 一覧パネルと同じく、「検索条件」の表（投稿（固定ページ）：#ID）・全○件・15行分の高さでのスクロール・見出しでの並べ替え・ページ送り・DB と設定（歯車）のアイコンを出す。
 * DB のアイコンは、BlogOS の DB の一覧を、この記事の行の ID の条件で開く。条件パネル・履歴パネルは出さない（詳細の画面の中のパネルのため）。
 * 1つの画面に一覧がいくつもあるため、URL の引数の頭（prefix）を一覧ごとに分ける。設定は、投稿と固定ページで同じ。
 */
abstract class ArticleDetailList extends ListDefinition
{
    /** 開いている記事（表示項目のポップアップの「更新」では使わない） */
    protected Post|Page|null $article = null;

    public function forArticle(Post|Page $article): static
    {
        $this->article = $article;

        return $this;
    }

    public function filterable(): bool
    {
        return false;
    }

    public function history(): ?array
    {
        return null;
    }

    /**
     * 記事を指す列（投稿は post_id、固定ページは page_id）
     */
    protected function articleColumn(): string
    {
        return $this->article instanceof Page ? 'page_id' : 'post_id';
    }

    public function scope(Builder $query, string $alias): void
    {
        $this->scopeSelectedBlog($query, $alias);
        $query->where("{$alias}.{$this->articleColumn()}", $this->article?->id ?? 0);
    }

    /**
     * 「検索条件」の表：投稿（固定ページ）：#ID
     */
    public function fixedConditions(): array
    {
        return $this->article !== null ? [($this->article instanceof Page ? '固定ページ' : '投稿') => '#' . $this->article->id] : [];
    }

    /**
     * DB のアイコン：この記事の行の ID の集まり（開く先で、記事を選ぶ条件にする）
     */
    public function carriedFilters(): array
    {
        if ($this->article === null) {
            return [];
        }
        $ids = DB::table($this->table())->where($this->articleColumn(), $this->article->id)->orderBy('id')->pluck('id')->map(fn ($id) => (string) $id)->all();

        return ['base.id' => $ids !== [] ? $ids : [ListTable::NULL]];
    }

    /**
     * 記事の詳細の画面の URL（投稿・固定ページの名前の項目のリンク）
     */
    public function recordUrl(string $table, mixed $id): ?string
    {
        return match ($table) {
            'posts' => route('articles.show', ['type' => 'posts', 'id' => $id]),
            'pages' => route('articles.show', ['type' => 'pages', 'id' => $id]),
            default => parent::recordUrl($table, $id),
        };
    }

    public function emptyText(): string
    {
        return 'ありません。';
    }
}
