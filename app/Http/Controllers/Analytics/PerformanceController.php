<?php

namespace App\Http\Controllers\Analytics;

use App\Http\Controllers\Concerns\UsesSelectedBlog;
use App\Http\Controllers\Controller;
use App\Services\Google\ArticlePerformanceService;
use App\Services\Quality\QualityStandardLoader;
use App\Support\SortableList;
use Illuminate\Http\Request;

/**
 * 記事の実績と次にやること（品質評価の第4層。D-47 S4）。
 */
class PerformanceController extends Controller
{
    use UsesSelectedBlog;

    public function index(Request $request, ArticlePerformanceService $service, QualityStandardLoader $loader)
    {
        $blog = $this->selectedBlog();
        $days = in_array((int) $request->query('days'), [28, 90], true) ? (int) $request->query('days') : 28;
        $action = array_key_exists((string) $request->query('action'), ArticlePerformanceService::ACTIONS) ? (string) $request->query('action') : null;

        $rows = $service->rows($blog, $days);
        $counts = array_fill_keys(array_keys(ArticlePerformanceService::ACTIONS), 0);
        foreach ($rows as $row) {
            foreach ($row['actions'] as $key) {
                $counts[$key]++;
            }
        }

        return view('analytics.performance', [
            'blog'     => $blog,
            'days'     => $days,
            'period'   => $service->period($blog, $days),
            // 一覧：共通の表（全○件・見出しでの並べ替え・最初は次にやることがある順（↑）・ページ送り。D-193-07）。
            // アフィリエイトのクリックの多い順（D-91-07）は、その列の見出しで並べ替える（以前の ?sort=affiliate のリンクの代わり）
            'rows'     => new SortableList($action !== null ? array_values(array_filter($rows, fn ($row) => in_array($action, $row['actions'], true))) : $rows, 'articles', [
                'title'       => fn ($row) => $row['article']->title_raw ?: '（タイトルなし）',
                'index'       => fn ($row) => $row['index']?->label(),
                'impressions' => fn ($row) => $row['metrics']['impressions'],
                'clicks'      => fn ($row) => $row['metrics']['clicks'],
                'ctr'         => fn ($row) => $row['metrics']['impressions'] > 0 ? $row['metrics']['ctr'] : null,
                'position'    => fn ($row) => $row['metrics']['position'],
                'views'       => fn ($row) => $row['metrics']['views'],
                'engagement'  => fn ($row) => $row['metrics']['engagement_rate'],
                'affiliate'   => fn ($row) => $row['metrics']['affiliate_clicks'],
                'evaluation'  => fn ($row) => $row['evaluation']?->score,
                // 次にやることがある記事が先（同じなら、表示回数・ページビューの多い順。ArticlePerformanceService::rows() の並び）
                'actions'     => fn ($row) => $row['actions'] === [] ? 1 : 0,
            ], ['actions', 'asc'], $request),
            // 期間・次にやることの絞り込みのリンクに引き継ぐ、表の並べ替え
            'sortQuery' => array_filter($request->only(['articles_sort', 'articles_dir']), fn ($value) => is_string($value) && $value !== ''),
            'counts'   => $counts,
            'action'   => $action,
            'affiliateTotal' => array_sum(array_map(fn ($row) => $row['metrics']['affiliate_clicks'], $rows)),
            'actions'  => ArticlePerformanceService::ACTIONS,
            'standard' => $loader->load($blog->quality_profile),
        ]);
    }
}
