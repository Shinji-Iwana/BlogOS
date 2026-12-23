<?php

namespace App\Services\Dashboard;

use App\Enums\DraftState;
use App\Models\Blog;
use App\Services\PageSpeed\PageSpeedReportService;
use App\Services\ServerStatusService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * トップページ（ironman）の、数字のパネルのデータ（D-206）。
 *
 * 記事ステータス・アクセス解析（直近30日）・収益サマリー（今月）・SEOスコア・DB の使用率。
 * どれも DB を読むだけ。パネルの右上の判定（ok・warn・error・none）も、ここで決める（判定の基準は D-206-03）。
 */
class DashboardOverviewService
{
    /** 前の期間より、この割合（%）以上減ったら注意（アクセス解析・収益サマリー） */
    public const DROP_WARN_PERCENT = 20.0;

    /** 点数の区切り（SEOスコアと、その4つの項目。円グラフの区切りと同じ） */
    public const SCORE_OK = 90.0;

    public const SCORE_WARN = 50.0;

    /** DB の使用率の区切り（%） */
    public const DB_WARN_PERCENT = 50.0;

    public const DB_ERROR_PERCENT = 80.0;

    public function __construct(
        protected PageSpeedReportService $pageSpeed,
        protected ServerStatusService $server,
    ) {
    }

    /**
     * 記事ステータス：公開済み（と直近7日に公開した数）・下書き・予約投稿・リライト待ち（作業中の編集案）。内部リンク切れの数は、状態のパネルの値を使う
     *
     * @return array{published: int, published_week: int, drafts: int, future: int, rewrite: int}
     */
    public function articles(Blog $blog): array
    {
        $posts = DB::table('posts')->where('blog_id', $blog->id)->whereNull('wordpress_deleted_at');

        return [
            'published'      => (clone $posts)->where('status', 'publish')->count(),
            'published_week' => (clone $posts)->where('status', 'publish')->where('wordpress_date', '>=', now()->subDays(7))->count(),
            'drafts'         => (clone $posts)->where('status', 'draft')->count(),
            'future'         => (clone $posts)->where('status', 'future')->count(),
            'rewrite'        => DB::table('article_drafts')->where('blog_id', $blog->id)->where('state', DraftState::Editing->value)->count(),
        ];
    }

    /**
     * アクセス解析：GA4 の最後の日までの30日の PV（日ごと）と、その前の30日との増減
     *
     * @return array{state: string, pv: int, change: float|null, users: int, days: array<string, int>, from: Carbon|null, to: Carbon|null}
     */
    public function access(Blog $blog): array
    {
        $last = DB::table('google_analytics_site_daily')->where('blog_id', $blog->id)->max('date');
        if ($last === null) {
            return ['state' => DashboardStatusService::NONE, 'pv' => 0, 'change' => null, 'users' => 0, 'days' => [], 'from' => null, 'to' => null];
        }

        $to = Carbon::parse($last)->startOfDay();
        $from = $to->copy()->subDays(29);
        $range = fn (Carbon $a, Carbon $b) => DB::table('google_analytics_site_daily')->where('blog_id', $blog->id)->whereBetween('date', [$a->toDateString(), $b->toDateString()]);
        $stored = $range($from, $to)->pluck('screen_page_views', 'date')->all();
        $days = [];
        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            $days[$day->toDateString()] = (int) ($stored[$day->toDateString()] ?? 0);
        }
        $pv = array_sum($days);
        $previous = (int) $range($from->copy()->subDays(30), $from->copy()->subDay())->sum('screen_page_views');
        $change = $previous > 0 ? round(($pv - $previous) / $previous * 100, 1) : null;

        return [
            'state'  => $this->dropState($change),
            'pv'     => $pv,
            'change' => $change,
            'users'  => (int) $range($from, $to)->sum('active_users'),
            'days'   => $days,
            'from'   => $from,
            'to'     => $to,
        ];
    }

    /**
     * 収益サマリー：AdSense の最後の日の月の、月初からの収益と、先月の同じ日までとの増減（ほかの ASP はまだつないでいない）
     *
     * @return array{state: string, month: Carbon|null, adsense: float, change: float|null}
     */
    public function revenue(Blog $blog): array
    {
        $last = DB::table('google_adsense_site_daily')->where('blog_id', $blog->id)->max('date');
        if ($last === null) {
            return ['state' => DashboardStatusService::NONE, 'month' => null, 'adsense' => 0.0, 'change' => null];
        }

        $to = Carbon::parse($last)->startOfDay();
        $start = $to->copy()->startOfMonth();
        $sum = fn (Carbon $a, Carbon $b) => (float) DB::table('google_adsense_site_daily')->where('blog_id', $blog->id)
            ->whereBetween('date', [$a->toDateString(), $b->toDateString()])->sum('estimated_earnings');
        $adsense = $sum($start, $to);
        $previousStart = $start->copy()->subMonthNoOverflow();
        $previous = $sum($previousStart, $previousStart->copy()->addDays($to->day - 1)->min($previousStart->copy()->endOfMonth()));
        $change = $previous > 0 ? round(($adsense - $previous) / $previous * 100, 1) : null;

        return ['state' => $this->dropState($change), 'month' => $to, 'adsense' => $adsense, 'change' => $change];
    }

    /**
     * SEOスコア：4つの項目（内部リンク・コンテンツ品質・検索エンジン向け・ページの速さ。どれも 100点満点）の平均（値のある項目だけで出す）
     *
     * @return array{state: string, score: float|null, parts: list<array{label: string, value: float|null, state: string, tip: string}>}
     */
    public function seo(Blog $blog): array
    {
        $published = DB::table('posts')->where('blog_id', $blog->id)->where('status', 'publish')->whereNull('wordpress_deleted_at')->pluck('id');

        // 内部リンク：ほかの記事からリンクされている記事の割合（公開中の記事のうち）
        $linked = $published->isEmpty() ? 0 : DB::table('internal_links')->where('blog_id', $blog->id)->whereIn('target_post_id', $published)->distinct()->count('target_post_id');
        $inner = $published->isNotEmpty() ? round($linked / $published->count() * 100, 1) : null;

        // コンテンツ品質：公開中の記事の、一番新しい品質評価の点数の平均
        $scores = DB::table('article_evaluations as e')->join('posts as p', 'p.id', '=', 'e.post_id')
            ->where('e.blog_id', $blog->id)->where('p.status', 'publish')->whereNull('p.wordpress_deleted_at')
            ->whereIn('e.id', DB::table('article_evaluations')->whereNotNull('post_id')->whereNotNull('score')->selectRaw('max(id)')->groupBy('post_id'))
            ->pluck('e.score');
        $quality = $scores->isNotEmpty() ? round((float) $scores->avg(), 1) : null;

        // 検索エンジン向け・ページの速さ：PageSpeed Insights（携帯）の「SEO」「パフォーマンス」の点数の平均
        $summary = $this->pageSpeed->summary($blog->id, 'mobile');

        $parts = [];
        foreach ([
            ['内部リンク', $inner, 'ほかの記事からリンクされている記事の割合（公開中の記事のうち）'],
            ['コンテンツ品質', $quality, '品質評価の点数の平均（公開中の記事の、一番新しい評価）'],
            ['検索エンジン向け', $summary['categories']['seo_score']['average'] ?? null, 'PageSpeed Insights の「SEO」の点数の平均（携帯）'],
            ['ページの速さ', $summary['categories']['performance_score']['average'] ?? null, 'PageSpeed Insights の「パフォーマンス」の点数の平均（携帯）'],
        ] as [$label, $value, $tip]) {
            $parts[] = ['label' => $label, 'value' => $value, 'state' => $this->scoreState($value), 'tip' => $tip];
        }
        $values = array_values(array_filter(array_column($parts, 'value'), fn ($value) => $value !== null));
        $score = $values !== [] ? round(array_sum($values) / count($values)) : null;

        return ['state' => $this->scoreState($score), 'score' => $score, 'parts' => $parts];
    }

    /**
     * DB の使用率：BlogOS の DB と、ブログの WordPress の DB（BlogOS の DB のユーザーで見えるもの。見えなければ値なし）。
     * XServer情報と同じ計算（データと索引の合計 ÷ 上限の設定）。テーブルごとの件数は数えないため軽い（キャッシュは DB に書くため使わない）
     *
     * @return array{state: string, items: list<array{key: string, label: string, sub: string, bytes: int|null, percent: float|null}>, capacity_bytes: int|null}
     */
    public function database(Blog $blog): array
    {
        $own = $this->server->usage();
        $schema = rescue(fn () => $this->server->wordPressSchemaFor($blog), null, false);
        $wordpress = $schema !== null ? $this->server->usage($schema) : null;
        $percent = fn (?array $usage) => $usage !== null && $usage['usage_ratio'] !== null ? round($usage['usage_ratio'] * 100, 1) : null;

        $items = [
            ['key' => 'blogos', 'label' => 'BlogOS', 'sub' => '', 'bytes' => $own['total_bytes'], 'percent' => $percent($own)],
            ['key' => 'wordpress', 'label' => 'ブログ', 'sub' => 'WordPress', 'bytes' => $wordpress['total_bytes'] ?? null, 'percent' => $percent($wordpress)],
        ];
        $worst = max(array_map(fn ($item) => $item['percent'] ?? -1, $items));
        $state = match (true) {
            $worst < 0                       => DashboardStatusService::NONE,
            $worst >= self::DB_ERROR_PERCENT => DashboardStatusService::ERROR,
            $worst >= self::DB_WARN_PERCENT  => DashboardStatusService::WARN,
            default                          => DashboardStatusService::OK,
        };

        return ['state' => $state, 'items' => $items, 'capacity_bytes' => $own['capacity_bytes']];
    }

    /**
     * 点数（100点満点）の判定：90 以上 ok・50 以上 warn・それ未満 error（値がなければ none）
     */
    public function scoreState(?float $score): string
    {
        return match (true) {
            $score === null            => DashboardStatusService::NONE,
            $score >= self::SCORE_OK   => DashboardStatusService::OK,
            $score >= self::SCORE_WARN => DashboardStatusService::WARN,
            default                    => DashboardStatusService::ERROR,
        };
    }

    /**
     * 前の期間との増減の判定：DROP_WARN_PERCENT 以上減ったら warn（比べる値がなければ none）
     */
    protected function dropState(?float $change): string
    {
        return match (true) {
            $change === null                    => DashboardStatusService::NONE,
            $change <= -self::DROP_WARN_PERCENT => DashboardStatusService::WARN,
            default                             => DashboardStatusService::OK,
        };
    }
}
