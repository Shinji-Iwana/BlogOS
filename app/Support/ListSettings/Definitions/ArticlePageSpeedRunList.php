<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\PageSpeedRun;
use Illuminate\Database\Query\Builder;

/**
 * PageSpeed Insights詳細（記事ごと）の「PageSpeed Insights測定履歴」パネルの一覧（D-194-03。D-195-01 で投稿詳細・固定ページ詳細から移した。以前は「ページの速さ（PageSpeed Insights）」パネルの中の、たたんだ「測定の記録」の表）。
 *
 * 行：開いている記事の測定の記録。並べ替えていないときは、測った日時の新しい順（見出しに ↓）。
 * 項目は、PageSpeed Insightsとの同期履歴一覧（PageSpeedRunList）と同じ列から選べる。この記事だけのため、最初の設定に「対象」の列は置かない。
 * 最初の設定（⑦）：ID・日時・端末・結果・4つの点数（以前の表と同じ）
 */
final class ArticlePageSpeedRunList extends ArticleDetailList
{
    public function key(): string
    {
        return 'article-pagespeed-runs';
    }

    /**
     * 表示項目のポップアップの題名は「画面名＋パネル名＋表示項目」（PageSpeed Insights詳細測定履歴表示項目）
     */
    public function title(): string
    {
        return 'PageSpeed Insights詳細測定履歴';
    }

    /**
     * 1つの画面に一覧がいくつもあるため、URL の引数の頭を分ける
     */
    public function prefix(): string
    {
        return 'psi_';
    }

    public function table(): string
    {
        return 'pagespeed_runs';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.started_at', 'label' => '日時'],
            ['key' => 'base.strategy', 'label' => '端末'],
            ['key' => 'base.status', 'label' => '結果'],
            ['key' => 'base.performance_score', 'label' => 'パフォーマンス'],
            ['key' => 'base.accessibility_score', 'label' => 'ユーザー補助'],
            ['key' => 'base.best_practices_score', 'label' => 'おすすめの方法'],
            ['key' => 'base.seo_score', 'label' => 'SEO'],
        ];
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderByDesc("{$alias}.started_at")->orderByDesc("{$alias}.id");
    }

    public function defaultSort(): ?array
    {
        return ['base.started_at', 'desc'];
    }

    public function choices(): array
    {
        return [
            'base.trigger'         => PageSpeedRun::TRIGGERS,
            'base.field_category'  => PageSpeedRun::FIELD_CATEGORIES,
            'base.origin_category' => PageSpeedRun::FIELD_CATEGORIES,
        ];
    }

    public function formats(): array
    {
        return [
            'base.lcp_ms' => fn ($value) => $value !== null ? number_format($value / 1000, 1) . '秒' : null,
            'base.cls'    => fn ($value) => $value !== null ? number_format((float) $value, 3) : null,
            'base.tbt_ms' => fn ($value) => $value !== null ? number_format((int) $value) . 'ms' : null,
        ];
    }
}
