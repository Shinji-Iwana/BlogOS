<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\Tag;
use App\Support\ListSettings\ListTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * タグ詳細（/tags/{id}）の「関連記事」パネルの一覧（D-161-01。カテゴリ詳細の関連記事 CategoryArticleList と同じ形）。
 *
 * 行：このタグが付いた投稿（タグ一覧の「記事」の数と同じ。WordPress 側で削除されたものは除く）。
 * 一覧パネルと同じく、「検索条件」の表（タグ：このタグの名前）・全○件・15行を超える分のスクロール・ページ送り・設定（歯車）のアイコンを出す。
 * ページ送りのある表は DB のアイコンも出す（D-160-03）：BlogOS の DB の投稿の一覧を、この投稿の ID の集まりを条件にして開く。
 * 条件パネル・変更履歴パネルは出さない（詳細の画面の中のパネルのため）。並べ替えていないときは、公開日の新しい順（見出しに ↓）。
 * 中身（項目・リンク）は投稿一覧（ArticleList）と同じ。設定は投稿一覧と分ける（キー tag-articles）。
 */
final class TagArticleList extends ArticleList
{
    /** 詳細を開いているタグ（表示項目のポップアップの「更新」では使わない） */
    protected ?Tag $tag = null;

    public function forTag(Tag $tag): static
    {
        $this->tag = $tag;

        return $this;
    }

    protected function type(): string
    {
        return 'posts';
    }

    public function key(): string
    {
        return 'tag-articles';
    }

    /**
     * 表示項目のポップアップの題名は「画面名＋パネル名＋表示項目」（タグ詳細関連記事表示項目）
     */
    public function title(): string
    {
        return 'タグ詳細関連記事';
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
     * 条件パネルは出さない（行は、いつもこのタグの投稿）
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
        $query->whereExists(fn (Builder $q) => $q->from('post_tags')->whereColumn('post_tags.post_id', "{$alias}.id")
            ->where('post_tags.tag_id', $this->tag?->id ?? 0));
    }

    /**
     * DB のアイコン：このタグが付いた投稿（WordPress で削除されたものを除く）の ID の集まりを、開く先の ID の条件にする
     */
    public function carriedFilters(): array
    {
        $ids = $this->tag === null ? [] : DB::table('post_tags')->join('posts', 'posts.id', '=', 'post_tags.post_id')
            ->where('post_tags.tag_id', $this->tag->id)->whereNull('posts.wordpress_deleted_at')
            ->orderBy('posts.id')->pluck('posts.id')->map(fn ($id) => (string) $id)->all();

        return ['base.id' => $ids !== [] ? $ids : [ListTable::NULL]];
    }

    /**
     * 「検索条件」の表：タグと、このタグの名前
     */
    public function fixedConditions(): array
    {
        return $this->tag !== null ? ['タグ' => $this->tag->name] : [];
    }

    public function emptyText(): string
    {
        return 'このタグの記事はありません。';
    }
}
