<?php

namespace App\Http\Controllers;

use App\Models\PageSpeedRun;
use App\Repositories\ArticleRepository;
use App\Repositories\BlogRepository;
use App\Services\PageSpeed\PageSpeedReportService;
use App\Services\PageSpeed\PageSpeedService;
use App\Support\SortableList;
use App\Support\ListSettings\Definitions\PageSpeedRunList;
use App\Support\ListSettings\ListTable;
use Illuminate\Http\Request;

/**
 * PageSpeed Insights（D-78）
 */
class PageSpeedController extends Controller
{
    /**
     * PageSpeed Insights情報（メニューの「情報」）：選択中のブログのサイト全体のまとめ・多い問題・記事ごとの最新の結果（携帯・デスクトップを切り替える）
     */
    public function index(Request $request, BlogRepository $blogRepository, PageSpeedService $service, PageSpeedReportService $report)
    {
        $blog = $blogRepository->findSelected();
        $strategy = array_key_exists((string) $request->query('strategy'), PageSpeedRun::STRATEGIES) ? (string) $request->query('strategy') : 'mobile';
        // 多い問題・記事ごとの最新の結果の表（共通の一覧パネルと同じ見た目。見出しで並べ替え。D-177-01）。
        // 多い問題は記事の数の多い順（↓）、記事ごとの最新の結果はパフォーマンスの低い順（↑。以前の「並び：」のリンクと sort の引数はなくした）
        $failures = new SortableList($blog ? $report->frequentFailures($blog->id, $strategy) : [], 'failures', [
            'title'      => 'title',
            'categories' => fn ($failure) => implode(' / ', array_map(fn ($key) => PageSpeedReportService::AUDIT_CATEGORIES[$key] ?? $key, $failure['categories'])),
            'count'      => 'count',
        ], ['count', 'desc']);
        $articles = new SortableList($blog ? $report->articles($blog->id, $strategy) : [], 'articles', [
            'target'      => fn ($run) => $run->targetLabel(),
            'performance' => 'performance_score',
            'accessibility' => 'accessibility_score',
            'best'        => 'best_practices_score',
            'seo'         => 'seo_score',
            'lcp'         => 'lcp_ms',
            'cls'         => fn ($run) => $run->cls !== null ? (float) $run->cls : null,
            'tbt'         => 'tbt_ms',
            'field'       => fn ($run) => $run->field_category ? (PageSpeedRun::FIELD_CATEGORIES[$run->field_category] ?? $run->field_category) : null,
            'at'          => 'started_at',
        ], ['performance', 'asc']);

        $home = $blog ? $report->latestForHome($blog->id, $strategy) : null;

        return view('pagespeed.index', [
            'blog'       => $blog,
            'strategy'   => $strategy,
            'configured' => $service->isConfigured(),
            'home'       => $home,
            // 「トップページ：合格しなかった項目」パネルの共通の表（最初は区分の順。D-196-01。以前は「トップページ」パネルの中のたたんだ列挙）
            'homeAudits' => PageSpeedReportService::auditList($home, 'home_audits', $request),
            'summary'    => $blog ? $report->summary($blog->id, $strategy) : null,
            'failures'   => $failures,
            'articles'   => $articles,
            'latest'     => $blog ? PageSpeedRun::where('blog_id', $blog->id)->latest('started_at')->latest('id')->first() : null,
        ]);
    }

    /**
     * PageSpeed Insightsとの同期履歴（メニューの「履歴」）：選択中のブログの測定の記録（新しい順）
     */
    /**
     * 測定の記録の条件パネル・一覧パネルは、表示項目の設定で決める（D-153。PageSpeedRunList）
     */
    public function runs(Request $request, BlogRepository $blogRepository, PageSpeedService $service)
    {
        $blog = $blogRepository->findSelected();

        return view('pagespeed.runs', [
            'blog'       => $blog,
            'list'       => new ListTable(app(PageSpeedRunList::class), $request),
            'latest'     => $blog ? PageSpeedRun::where('blog_id', $blog->id)->latest('started_at')->latest('id')->first() : null,
            'configured' => $service->isConfigured(),
        ]);
    }

    /**
     * 今すぐ測定（記事の画面・PageSpeed Insights情報の画面のトップページ）：携帯・デスクトップの2回を Queue に登録する。
     * type・id がなければ、選択中のブログのトップページを測る
     */
    public function measure(Request $request, BlogRepository $blogRepository, ArticleRepository $articles, PageSpeedService $service)
    {
        $validated = $request->validate([
            'type' => ['nullable', 'in:posts,pages'],
            'id'   => ['nullable', 'integer', 'required_with:type'],
        ]);
        $blog = $blogRepository->findSelected();
        abort_if($blog === null, 404, 'ブログが選択されていません。');

        if (! $service->isConfigured()) {
            return back()->withErrors(['pagespeed' => 'PageSpeed Insights の APIキーが設定されていません（.env の GOOGLE_PAGESPEED_API_KEY）。']);
        }

        $target = ['blog_id' => $blog->id, 'url' => $service->homeUrl($blog), 'post_id' => null, 'page_id' => null];
        if (isset($validated['type'])) {
            $article = $articles->find($blog->id, $validated['type'], (int) $validated['id']);
            abort_if($article === null || ! filled($article->link), 404);
            $target = [
                'blog_id' => $blog->id,
                'url'     => (string) $article->link,
                'post_id' => $validated['type'] === 'posts' ? $article->id : null,
                'page_id' => $validated['type'] === 'pages' ? $article->id : null,
            ];
        }

        $service->dispatch([$target], 'manual', $request->user()?->id);

        return back()->with('status', '携帯・デスクトップの測定を Queue に登録しました（1回に 10〜30秒かかります。ほかに待っている処理があると、もっとかかります。終わったら、この画面を開き直してください）。');
    }
}
