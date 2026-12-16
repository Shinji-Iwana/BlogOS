<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\ArticleRelation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\HtmlString;

/**
 * 投稿詳細・固定ページ詳細の「記事同士の関係」パネルの一覧（D-193-01。以前は決まった列の表と、表示件数の行）。
 *
 * 行：開いている記事の、ほかの記事との関係。並べ替えていないときは、関係・並び順の順（見出しの「関係」に ↑）。
 * 記事の名前から、その記事の詳細を開く。行ごとの「削除」は、表示項目の外の右端の列（list-panel の $rowActions）。
 * 本文からのリンク：設計上の関係と、本文の実際の内部リンクを比べ、リンク漏れを見つける（DATABASE 9-4。なしは赤）。
 * 最初の設定（⑦）：ID・関係・記事（計算した項目）・並び順・本文からのリンク（計算した項目。以前の表と同じ）
 */
final class ArticleRelationList extends ArticleDetailList
{
    public function key(): string
    {
        return 'article-relations';
    }

    public function title(): string
    {
        return '記事詳細記事同士の関係';
    }

    public function table(): string
    {
        return 'article_relations';
    }

    public function prefix(): string
    {
        return 'rel_';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.relation_type', 'label' => '関係'],
            ['key' => 'computed.related', 'label' => '記事'],
            ['key' => 'base.sort_order', 'label' => '並び順'],
            ['key' => 'computed.linked', 'label' => '本文からのリンク'],
        ];
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderBy("{$alias}.relation_type")->orderBy("{$alias}.sort_order")->orderBy("{$alias}.id");
    }

    public function defaultSort(): ?array
    {
        return ['base.relation_type', 'asc'];
    }

    public function computed(): array
    {
        return [
            // 記事：関係の相手の記事のタイトル（記事の詳細へのリンク）
            'related' => [
                'name'   => '記事（関係の相手）',
                'type'   => 'text',
                'load'   => $this->perModel(ArticleRelation::class, function (ArticleRelation $relation) {
                    $related = $relation->relatedPost ?? $relation->relatedPage;

                    return $related !== null
                        ? new HtmlString('<a href="' . e(route('articles.show', ['type' => $relation->relatedPost ? 'posts' : 'pages', 'id' => $related->id])) . '">' . e($related->title_raw ?: '（タイトルなし）') . '</a>')
                        : null;
                }, ['relatedPost:id,title_raw', 'relatedPage:id,title_raw']),
                'filter' => null,
            ],
            // 本文からのリンク：この記事の本文に、関係の相手へのリンクがあるか（あり・なし）
            'linked' => [
                'name'   => '本文からのリンク（あり・なし）',
                'type'   => 'text',
                'sql'    => fn (string $alias) => "case when exists (select 1 from internal_links as il where il.blog_id = {$alias}.blog_id"
                    . " and ((il.post_id is not null and il.post_id = {$alias}.post_id) or (il.page_id is not null and il.page_id = {$alias}.page_id))"
                    . " and ((il.target_post_id is not null and il.target_post_id = {$alias}.related_post_id) or (il.target_page_id is not null and il.target_page_id = {$alias}.related_page_id)))"
                    . " then 'あり' else 'なし' end",
                'filter' => null,
                'format' => fn ($value) => $value === 'なし' ? new HtmlString('<strong class="text-error">なし</strong>') : $value,
            ],
        ];
    }

    public function emptyText(): string
    {
        return '登録されていません。';
    }
}
