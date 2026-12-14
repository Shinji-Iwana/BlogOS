<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\Page;
use App\Models\Post;
use App\Support\ListSettings\ListTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * 投稿詳細・固定ページ詳細（/articles/{type}/{id}）の「反映記録」パネルの一覧（D-189-02。以前は「#ID 操作 / 状態 / 日時（承認）」の列挙）。
 *
 * 行：開いている記事の WordPress への反映の記録（記事・その編集案から反映したもの）。並べ替えていないときは、新しい順（ID の降順。見出しに ↓）。
 * 一覧パネルと同じく、「検索条件」の表（投稿（固定ページ）：#ID）・全○件・15行を超える分のスクロール・見出しでの並べ替え・ページ送り・DB と設定（歯車）のアイコンを出す。
 * DB のアイコンは、BlogOS の DB の反映の記録の一覧を、この記事の条件で開く。条件パネル・その下の履歴パネルは出さない（詳細の画面の中のパネルのため）。
 * 項目・リンク・行の色は、WordPress反映履歴一覧（PushOperationList）と同じ。この記事だけのため、最初の設定に「対象」の列は置かない。
 * 設定は、WordPress反映履歴一覧と分ける（キー article-push-operations。投稿と固定ページで同じ設定）。
 * 最初の設定（⑦）：ID・操作・状態・承認・日時・メッセージ（以前の列挙と同じ中身に、メッセージを足した）
 */
final class ArticlePushOperationList extends PushOperationList
{
    /** 開いている記事（表示項目のポップアップの「更新」では使わない） */
    protected Post|Page|null $article = null;

    public function forArticle(Post|Page $article): static
    {
        $this->article = $article;

        return $this;
    }

    public function key(): string
    {
        return 'article-push-operations';
    }

    /**
     * 表示項目のポップアップの題名は「画面名＋パネル名＋表示項目」（記事詳細反映記録表示項目）
     */
    public function title(): string
    {
        return '記事詳細反映記録';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.operation', 'label' => '操作'],
            ['key' => 'base.state', 'label' => '状態'],
            ['key' => 'approved_by.name', 'label' => '承認'],
            ['key' => 'base.created_at', 'label' => '日時'],
            ['key' => 'base.message', 'label' => 'メッセージ'],
        ];
    }

    /**
     * 条件パネルは出さない（行は、いつもこの記事の反映の記録）
     */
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
        parent::scope($query, $alias);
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
     * DB のアイコン：この記事の反映の記録の ID の集まり（開く先で、記事を選ぶ条件にする）
     */
    public function carriedFilters(): array
    {
        if ($this->article === null) {
            return [];
        }
        $ids = DB::table($this->table())->where($this->articleColumn(), $this->article->id)->orderBy('id')->pluck('id')->map(fn ($id) => (string) $id)->all();

        return ['base.id' => $ids !== [] ? $ids : [ListTable::NULL]];
    }

    public function emptyText(): string
    {
        return 'ありません。';
    }
}
