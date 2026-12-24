<?php

namespace App\Services\Dashboard;

use App\Enums\DraftState;
use App\Models\ArticleDraft;
use App\Models\Blog;
use App\Models\Post;
use App\Services\Articles\InternalLinkChecker;
use App\Support\DatabaseColumns;
use App\Support\ValueLabels;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * トップページ（ironman）の、ワイドモニターの幅でだけ出す詳細のパネルのデータ（D-208）。
 *
 * カテゴリ別（記事ステータスの詳しい版）・検索での結果（SEOスコアの詳しい版）・流入元と人気の記事（アクセス解析の詳しい版）・
 * 収益の推移（収益サマリーの詳しい版）。どれも DB を読むだけ。出す幅は css/components/dashboard-wide.css
 */
class DashboardDetailService
{
    /** 記事ステータスと同じ5つ（列の順） */
    public const ARTICLE_KEYS = ['published', 'drafts', 'future', 'rewrite', 'broken'];

    /** 検索での結果の区切り（%）：[良好の下限, 改善が必要の下限] */
    public const INDEX_GRADES = [80.0, 50.0];

    public const TOP10_GRADES = [50.0, 20.0];

    /** 1ページ目とみなす平均掲載順位 */
    public const TOP_POSITION = 10.0;

    /**
     * カテゴリ別：一番上のカテゴリごとに、記事ステータスと同じ5つの数（下のカテゴリは children に、深さ付きで並べる）。
     * 1つの記事が2つのカテゴリにあれば両方で数え、上のカテゴリは下のカテゴリの記事も1回ずつ数える。
     * リライト待ちは作業中の編集案（もとの記事のカテゴリ。新しい記事の編集案は、編集案のカテゴリ）、内部リンク切れは投稿から出ているリンクの数
     *
     * @return array{rows: list<array{id: int, name: string, counts: array<string, int>, children: list<array{id: int, name: string, depth: int, counts: array<string, int>}>}>, broken: int}
     */
    public function categories(Blog $blog, InternalLinkChecker $links): array
    {
        $categories = DB::table('categories')->where('blog_id', $blog->id)->whereNull('wordpress_deleted_at')->orderBy('id')
            ->get(['id', 'name', 'parent_id', 'wordpress_id'])->keyBy('id');
        $counts = $categories->map(fn () => array_fill_keys(self::ARTICLE_KEYS, 0))->all();

        // カテゴリと、その上のカテゴリ全て（同じ記事を、同じカテゴリで2回数えない）
        $withParents = function (array $ids) use ($categories): array {
            $all = [];
            foreach ($ids as $id) {
                while ($id && isset($categories[$id]) && ! isset($all[$id])) {
                    $all[$id] = true;
                    $id = (int) $categories[$id]->parent_id;
                }
            }

            return array_keys($all);
        };
        $postCategories = DB::table('post_categories as pc')->join('posts as p', 'p.id', '=', 'pc.post_id')->where('p.blog_id', $blog->id)
            ->get(['pc.post_id', 'pc.category_id'])->groupBy('post_id')->map(fn (Collection $rows) => $rows->pluck('category_id')->map(fn ($id) => (int) $id)->all());
        $add = function (array $ids, string $key) use (&$counts, $withParents): void {
            foreach ($withParents($ids) as $id) {
                $counts[$id][$key]++;
            }
        };

        $statuses = ['publish' => 'published', 'draft' => 'drafts', 'future' => 'future'];
        DB::table('posts')->where('blog_id', $blog->id)->whereNull('wordpress_deleted_at')->whereIn('status', array_keys($statuses))->get(['id', 'status'])
            ->each(fn ($post) => $add($postCategories[$post->id] ?? [], $statuses[$post->status]));

        $byWordPressId = $categories->keyBy('wordpress_id');
        ArticleDraft::where('blog_id', $blog->id)->where('state', DraftState::Editing->value)->get(['post_id', 'wordpress_category_ids'])
            ->each(fn (ArticleDraft $draft) => $add($draft->post_id !== null ? ($postCategories[$draft->post_id] ?? [])
                : collect($draft->wordpress_category_ids ?? [])->map(fn ($id) => $byWordPressId[$id]->id ?? null)->filter()->all(), 'rewrite'));

        foreach ($links->check($blog)['links'] as $issue) {
            if ($issue['kind'] === 'broken' && $issue['source'] instanceof Post) {
                $add($postCategories[$issue['source']->id] ?? [], 'broken');
            }
        }

        $childrenOf = $categories->groupBy(fn ($category) => (int) $category->parent_id);
        $descendants = function (int $id, int $depth) use (&$descendants, $childrenOf, $counts): array {
            $rows = [];
            foreach ($childrenOf[$id] ?? [] as $child) {
                $rows[] = ['id' => (int) $child->id, 'name' => $child->name, 'depth' => $depth, 'counts' => $counts[$child->id]];
                array_push($rows, ...$descendants((int) $child->id, $depth + 1));
            }

            return $rows;
        };
        $rows = $categories->filter(fn ($category) => $category->parent_id === null || ! isset($categories[$category->parent_id]))
            ->map(fn ($category) => ['id' => (int) $category->id, 'name' => $category->name, 'counts' => $counts[$category->id], 'children' => $descendants((int) $category->id, 1)])
            ->values()->all();

        return ['rows' => $rows, 'broken' => array_sum(array_map(fn ($row) => $row['counts']['broken'], $rows))];
    }

    /**
     * 検索での結果：インデックス率（公開中の記事のうち、Google の登録の確認で「登録済み」の割合。確認した記事のうち）と、
     * 1ページ目の割合（Search Console の最後の日までの28日で検索に出た公開中の記事のうち、平均掲載順位（表示回数で重みづけ）が10位以内の割合）。
     * 判定は、2つのうち悪い方
     *
     * @return array{state: string, index: array{rate: float|null, indexed: int, inspected: int, state: string}, top: array{rate: float|null, top: int, shown: int, position: float|null, ctr: float|null, state: string}}
     */
    public function search(Blog $blog): array
    {
        $published = DB::table('posts')->where('blog_id', $blog->id)->where('status', 'publish')->whereNull('wordpress_deleted_at')->pluck('id');

        $categories = DB::table('google_index_statuses')->where('blog_id', $blog->id)->whereIn('post_id', $published)
            ->groupBy('category')->selectRaw('category, count(*) as n')->pluck('n', 'category')->map(fn ($n) => (int) $n);
        $inspected = (int) $categories->sum();
        $indexed = (int) ($categories['indexed'] ?? 0);
        $indexRate = $inspected > 0 ? round($indexed / $inspected * 100, 1) : null;

        $last = DB::table('google_search_console_page_daily')->where('blog_id', $blog->id)->max('date');
        $pages = $last === null ? collect() : DB::table('google_search_console_page_daily')->where('blog_id', $blog->id)
            ->whereBetween('date', [Carbon::parse($last)->subDays(27)->toDateString(), $last])->whereIn('post_id', $published)
            ->groupBy('post_id')->selectRaw('post_id, sum(impressions) as impressions, sum(clicks) as clicks, sum(position * impressions) as weighted')
            ->get()->filter(fn ($row) => (int) $row->impressions > 0);
        $impressions = (int) $pages->sum('impressions');
        $top = $pages->filter(fn ($row) => $row->weighted / $row->impressions <= self::TOP_POSITION)->count();
        $topRate = $pages->isNotEmpty() ? round($top / $pages->count() * 100, 1) : null;

        $index = ['rate' => $indexRate, 'indexed' => $indexed, 'inspected' => $inspected, 'state' => $this->gradeState($indexRate, self::INDEX_GRADES)];
        $topResult = [
            'rate'     => $topRate,
            'top'      => $top,
            'shown'    => $pages->count(),
            'position' => $impressions > 0 ? round($pages->sum('weighted') / $impressions, 1) : null,
            'ctr'      => $impressions > 0 ? round($pages->sum('clicks') / $impressions * 100, 2) : null,
            'state'    => $this->gradeState($topRate, self::TOP10_GRADES),
        ];

        return ['state' => $this->worst([$index['state'], $topResult['state']]), 'index' => $index, 'top' => $topResult];
    }

    /**
     * 流入元と人気の記事：アクセス解析と同じ30日（GA4 の最後の日まで）の、流入元（チャネル。上位3つとその他）の PV の割合と、よく読まれた記事 TOP5
     *
     * @return array{from: Carbon|null, to: Carbon|null, channels: list<array{name: string, english: string, percent: float}>, pages: list<array{post_id: int, title: string, pv: int}>}
     */
    public function access(Blog $blog): array
    {
        $last = DB::table('google_analytics_site_daily')->where('blog_id', $blog->id)->max('date');
        if ($last === null) {
            return ['from' => null, 'to' => null, 'channels' => [], 'pages' => []];
        }
        $to = Carbon::parse($last)->startOfDay();
        $from = $to->copy()->subDays(29);
        $range = [$from->toDateString(), $to->toDateString()];

        $views = DB::table('google_analytics_page_channel_daily')->where('blog_id', $blog->id)->whereBetween('date', $range)
            ->groupBy('channel_group')->selectRaw('channel_group, sum(screen_page_views) as pv')->orderByDesc('pv')->pluck('pv', 'channel_group')->map(fn ($pv) => (int) $pv);
        $total = $views->sum();
        $shown = $views->take(3);
        if ($views->count() > 3) {
            $shown['Others'] = $total - $shown->sum();
        }
        // 流入元の日本語（BlogOS の DB の画面の列の説明と同じ。DatabaseColumns の channel_group）
        $channelNames = DatabaseColumns::describe('google_analytics_page_channel_daily', 'channel_group');
        $channels = $total > 0 ? $shown->map(fn ($pv, $name) => [
            'name'    => $name === 'Others' ? 'その他' : (ValueLabels::label($channelNames, $name) ?? $name),
            'english' => $name,
            'percent' => round($pv / $total * 100, 1),
        ])->values()->all() : [];

        $pages = DB::table('google_analytics_page_daily as g')->join('posts as p', 'p.id', '=', 'g.post_id')
            ->where('g.blog_id', $blog->id)->whereBetween('g.date', $range)
            ->groupBy('g.post_id', 'p.title_rendered')->selectRaw('g.post_id, p.title_rendered, sum(g.screen_page_views) as pv')
            ->orderByDesc('pv')->orderBy('g.post_id')->limit(5)->get()
            ->map(fn ($row) => ['post_id' => (int) $row->post_id, 'title' => html_entity_decode((string) $row->title_rendered, ENT_QUOTES | ENT_HTML5), 'pv' => (int) $row->pv])->all();

        return ['from' => $from, 'to' => $to, 'channels' => $channels, 'pages' => $pages];
    }

    /**
     * 収益の推移：AdSense の月ごとの収益（最後の日の月まで6か月）と、その月の指標
     * （月末の見込み＝1日あたりの収益 × 月の日数・ページ RPM・広告のクリック率・クリック単価）。ほかの ASP はまだつないでいない
     *
     * @return array{to: Carbon|null, months: list<array{month: Carbon, earnings: float}>, forecast: float|null, rpm: float|null, ctr: float|null, cpc: float|null}
     */
    public function revenue(Blog $blog): array
    {
        $last = DB::table('google_adsense_site_daily')->where('blog_id', $blog->id)->max('date');
        if ($last === null) {
            return ['to' => null, 'months' => [], 'forecast' => null, 'rpm' => null, 'ctr' => null, 'cpc' => null];
        }
        $to = Carbon::parse($last)->startOfDay();

        $months = [];
        $current = null;
        for ($back = 5; $back >= 0; $back--) {
            $month = $to->copy()->startOfMonth()->subMonthsNoOverflow($back);
            $sum = DB::table('google_adsense_site_daily')->where('blog_id', $blog->id)
                ->whereBetween('date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])
                ->selectRaw('sum(estimated_earnings) as earnings, sum(page_views) as page_views, sum(clicks) as clicks, sum(impressions) as impressions')->first();
            $months[] = ['month' => $month, 'earnings' => (float) $sum->earnings];
            $current = $sum;
        }
        $earnings = (float) $current->earnings;

        return [
            'to'       => $to,
            'months'   => $months,
            'forecast' => round($earnings / $to->day * $to->daysInMonth, 1),
            'rpm'      => (int) $current->page_views > 0 ? round($earnings / $current->page_views * 1000, 1) : null,
            'ctr'      => (int) $current->impressions > 0 ? round($current->clicks / $current->impressions * 100, 2) : null,
            'cpc'      => (int) $current->clicks > 0 ? round($earnings / $current->clicks, 1) : null,
        ];
    }

    /**
     * 割合（%）の判定：[良好の下限, 改善が必要の下限] で ok・warn・error（値がなければ none）
     *
     * @param  array{0: float, 1: float}  $grades
     */
    public function gradeState(?float $value, array $grades): string
    {
        return match (true) {
            $value === null      => DashboardStatusService::NONE,
            $value >= $grades[0] => DashboardStatusService::OK,
            $value >= $grades[1] => DashboardStatusService::WARN,
            default              => DashboardStatusService::ERROR,
        };
    }

    /**
     * 一番悪い判定（error → warn → ok → none の順）
     *
     * @param  list<string>  $states
     */
    protected function worst(array $states): string
    {
        foreach ([DashboardStatusService::ERROR, DashboardStatusService::WARN, DashboardStatusService::OK] as $state) {
            if (in_array($state, $states, true)) {
                return $state;
            }
        }

        return DashboardStatusService::NONE;
    }
}
