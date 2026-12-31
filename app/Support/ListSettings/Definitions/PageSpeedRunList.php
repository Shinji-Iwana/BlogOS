<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\PageSpeedRun;
use App\Support\ListSettings\ListDefinition;
use App\Support\UrlLink;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\HtmlString;

/**
 * PageSpeed Insightsとの同期履歴（/pagespeed/runs）の一覧（D-153）。
 *
 * 行：選択中のブログの測定の記録。並べ替えていないときは、開始の新しい順。
 * 最初の設定（⑦）：ID・日時・対象（計算した項目：記事の名前と URL）・端末・契機・結果・4つの点数・LCP・CLS・TBT・実際の利用者・
 * 問題（計算した項目：エラーと、合格しなかった項目の折りたたみ。以前は行の下の行に出した）
 */
final class PageSpeedRunList extends ListDefinition
{
    public function key(): string
    {
        return 'pagespeed-runs';
    }

    public function title(): string
    {
        return 'PageSpeed Insightsとの同期履歴一覧';
    }

    public function table(): string
    {
        return 'pagespeed_runs';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.started_at', 'label' => '日時'],
            ['key' => 'computed.target', 'label' => '対象'],
            ['key' => 'base.strategy', 'label' => '端末'],
            ['key' => 'base.trigger', 'label' => '契機'],
            ['key' => 'base.status', 'label' => '結果'],
            ['key' => 'base.performance_score', 'label' => 'パフォーマンス'],
            ['key' => 'base.accessibility_score', 'label' => 'ユーザー補助'],
            ['key' => 'base.best_practices_score', 'label' => 'おすすめの方法'],
            ['key' => 'base.seo_score', 'label' => 'SEO'],
            ['key' => 'base.lcp_ms', 'label' => 'LCP'],
            ['key' => 'base.cls', 'label' => 'CLS'],
            ['key' => 'base.tbt_ms', 'label' => 'TBT'],
            ['key' => 'base.field_category', 'label' => '実際の利用者'],
            ['key' => 'computed.problems', 'label' => '問題'],
        ];
    }

    public function scope(Builder $query, string $alias): void
    {
        $this->scopeSelectedBlog($query, $alias);
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderByDesc("{$alias}.started_at")->orderByDesc("{$alias}.id");
    }

    public function choices(): array
    {
        return [
            'base.trigger'        => PageSpeedRun::TRIGGERS,
            'base.field_category' => PageSpeedRun::FIELD_CATEGORIES,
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

    public function computed(): array
    {
        return [
            // 対象：記事の名前（トップページなど）と、測った URL（別のタブで開く）
            'target' => [
                'name' => '対象（名前と URL）',
                'type' => 'text',
                'load' => $this->perModel(PageSpeedRun::class, fn (PageSpeedRun $run) => new HtmlString(e($run->targetLabel())
                    . ($run->url ? '<br>' . UrlLink::html($run->url) : '')), ['post:id,title_raw', 'page:id,title_raw']),
            ],
            // 問題：エラーと、合格しなかった項目（折りたたみ）
            'problems' => [
                'name' => 'エラーと合格しなかった項目',
                'type' => 'long',
                'load' => $this->perModel(PageSpeedRun::class, function (PageSpeedRun $run) {
                    $html = $run->error ? '<span class="text-error">' . e($run->error) . '</span>' : '';
                    if ($run->failed_audits) {
                        $items = collect($run->failed_audits)->map(fn ($audit) => '<li>' . \App\Support\NumUnit::html($audit['title'] . (! empty($audit['display_value']) ? '（' . $audit['display_value'] . '）' : '')) . '</li>')->implode('');
                        $html .= '<details><summary>' . e('合格しなかった項目（' . count($run->failed_audits) . '件）') . '</summary><ul>' . $items . '</ul></details>';
                    }

                    return $html !== '' ? new HtmlString($html) : null;
                }),
            ],
        ];
    }
}
