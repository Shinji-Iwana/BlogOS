<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\Category;
use Illuminate\Database\Query\Builder;

/**
 * カテゴリ詳細（/categories/{id}）の「関連記事」パネルの一覧（D-154-02。以前は決まった列の表。D-145-02）。
 *
 * 行：このカテゴリが付いた投稿（カテゴリ一覧の「記事」の数と同じ。子・孫のカテゴリの投稿は含まない。WordPress 側で削除されたものは除く）。
 * 一覧パネルと同じく、「検索条件」の表（カテゴリ：このカテゴリの名前）・見出しでの並べ替え・ページ送り・設定（歯車）のアイコンを出す。
 * 条件パネル・DB のアイコン・変更履歴パネルは出さない（詳細の画面の中のパネルのため）。並べ替えていないときは、公開日の新しい順（見出しに ↓）。
 * 中身（項目・リンク）は投稿一覧（ArticleList）と同じ。設定は投稿一覧と分ける（キー category-articles）。
 * 最初の設定（⑦）：ID・タイトル（記事の詳細へのリンク）・ステータス・記事種類（以前の表と同じ）・公開日（並びを見出しの ↓ で見せるため）
 */
final class CategoryArticleList extends ArticleList
{
    /** 詳細を開いているカテゴリ（表示項目のポップアップの「更新」では使わない） */
    protected ?Category $category = null;

    public function forCategory(Category $category): static
    {
        $this->category = $category;

        return $this;
    }

    protected function type(): string
    {
        return 'posts';
    }

    public function key(): string
    {
        return 'category-articles';
    }

    /**
     * 表示項目のポップアップの題名は「画面名＋パネル名＋表示項目」（カテゴリ詳細関連記事表示項目）
     */
    public function title(): string
    {
        return 'カテゴリ詳細関連記事';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.title_raw', 'label' => 'タイトル'],
            ['key' => 'base.status', 'label' => 'ステータス'],
            ['key' => $this->management() . '.article_type', 'label' => '記事種類'],
            ['key' => 'base.wordpress_date_gmt', 'label' => '公開日'],
        ];
    }

    /**
     * 条件パネルは出さない（行は、いつもこのカテゴリの投稿）
     */
    public function filterable(): bool
    {
        return false;
    }

    public function history(): ?array
    {
        return null;
    }

    public function scope(Builder $query, string $alias): void
    {
        parent::scope($query, $alias);
        $query->whereExists(fn (Builder $q) => $q->from('post_categories')->whereColumn('post_categories.post_id', "{$alias}.id")
            ->where('post_categories.category_id', $this->category?->id ?? 0));
    }

    /**
     * 「検索条件」の表：カテゴリ（計算した項目 computed.categories の名前）と、このカテゴリの名前
     */
    public function fixedConditions(): array
    {
        return $this->category !== null ? ['カテゴリ' => $this->category->name] : [];
    }

    public function emptyText(): string
    {
        return 'このカテゴリの記事はありません。';
    }
}
