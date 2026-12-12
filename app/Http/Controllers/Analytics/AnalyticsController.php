<?php

namespace App\Http\Controllers\Analytics;

use App\Support\SortableList;
use App\Http\Controllers\Concerns\UsesSelectedBlog;
use App\Http\Controllers\Controller;
use App\Repositories\ArticleRepository;
use App\Repositories\GoogleMetricRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * 分析（選択中のブログのGoogleの指標。REQUIREMENTS 7-10〜7-12）。
 *
 * 保存済みのデータ（DB）から表示し、Google APIは呼ばない。
 */
class AnalyticsController extends Controller
{
    use UsesSelectedBlog;

    public const PERIODS = [7, 28, 90, 365];

    public function __construct(
        protected GoogleMetricRepository $metrics,
        protected ArticleRepository $articles,
    ) {
    }

    public function index(Request $request)
    {
        $blog = $this->selectedBlog();

        $days = in_array((int) $request->query('days'), self::PERIODS, true) ? (int) $request->query('days') : 28;
        [$from, $to] = self::period($days);

        // 記事ごと：共通の一覧の表（全○件・15行でスクロール・見出しで並べ替え・ページ送り。D-183-01）。最初は表示回数の多い順（↓）。
        // 記事のタイトルでも並べ替えるため、全件の記事を先に読む（以前の「並べ替え：」のリンクと sort の引数はなくした）
        $totals = $this->metrics->articleTotals($blog->id, $from, $to);
        $found = $this->articles->findMany($totals->pluck('post_id')->filter()->all(), $totals->pluck('page_id')->filter()->all());
        $rows = $totals->map(function ($row) use ($found) {
            $row->article = $row->post_id ? ($found['posts'][$row->post_id] ?? null) : ($found['pages'][$row->page_id] ?? null);

            return $row;
        });
        $articles = new SortableList($rows, 'articles', [
            'title'       => fn ($row) => $row->article ? ($row->article->title_raw ?: '（タイトルなし）') : null,
            'views'       => fn ($row) => (int) $row->views,
            'clicks'      => fn ($row) => (int) $row->clicks,
            'impressions' => fn ($row) => (int) $row->impressions,
            'ctr'         => fn ($row) => $row->impressions > 0 ? $row->clicks / $row->impressions : null,
            'position'    => fn ($row) => $row->position !== null ? (float) $row->position : null,
            'earnings'    => fn ($row) => (float) $row->earnings,
        ], ['views', 'desc'], $request);

        // 記事に対応付けられなかったページ：全件を、同じ共通の一覧の表で出す。最初は GA4 の表示回数の多い順（↓。D-183-02。以前は上位30件の箇条書き）
        $unresolved = new SortableList($this->metrics->unresolvedUrls($blog->id, $from, $to), 'unresolved', [
            'url'   => 'url',
            'value' => fn ($row) => (int) $row->value,
        ], ['value', 'desc'], $request);

        return view('analytics.index', [
            'blog'       => $blog,
            'days'       => $days,
            'from'       => $from,
            'to'         => $to,
            'site'       => $this->metrics->siteTotals($blog->id, $from, $to),
            'articles'   => $articles,
            'unresolved' => $unresolved,
        ]);
    }

    /**
     * 直近の日数の期間（昨日まで。表示用のタイムゾーンの日付）
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function period(int $days, int $offsetDays = 0): array
    {
        $to = Carbon::parse(Carbon::now(config('blogos.display_timezone'))->subDays(1 + $offsetDays)->toDateString());

        return [$to->copy()->subDays($days - 1), $to];
    }
}
