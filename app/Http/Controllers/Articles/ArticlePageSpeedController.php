<?php

namespace App\Http\Controllers\Articles;

use App\Http\Controllers\Concerns\UsesSelectedBlog;
use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Repositories\ArticleRepository;
use App\Services\PageSpeed\PageSpeedReportService;
use App\Support\ListSettings\Definitions\ArticlePageSpeedRunList;
use App\Support\ListSettings\ListTable;
use App\Support\SortableList;
use Illuminate\Http\Request;

/**
 * PageSpeed Insights詳細（記事ごと。D-195-01）。URL は /articles/{type}/{id}/pagespeed
 *
 * 以前は投稿詳細・固定ページ詳細にあった「ページの速さ（PageSpeed Insights）」「PageSpeed Insights測定履歴」
 * 「携帯：合格しなかった項目」「デスクトップ：合格しなかった項目」の4つのパネルを、そのままこの画面に移した。
 * 記事の詳細には、「ページの速さ」パネルの円グラフと、この画面を開く「詳細」ボタンだけを残す。
 *
 * 表示する内容はDBから読む。PageSpeed Insights の APIは呼ばない（測るのは「今すぐ測定」の Queue）。
 */
class ArticlePageSpeedController extends Controller
{
    use UsesSelectedBlog;

    public function __construct(
        protected ArticleRepository $articles,
    ) {
    }

    public function show(Request $request, string $type, int $id)
    {
        $blog = $this->selectedBlog();
        $article = $this->articles->find($blog->id, $type, $id);
        abort_if($article === null, 404);

        // 端末ごとの最新の結果（D-78）
        $pagespeed = app(PageSpeedReportService::class)->latestForArticle($article);

        return view('articles.pagespeed', [
            'type'      => $type,
            'article'   => $article,
            'isPost'    => $article instanceof Post,
            'pagespeed' => $pagespeed,
            // 「PageSpeed Insights測定履歴」パネル：共通の一覧パネル（D-194-03）
            'pagespeedRunList' => new ListTable(app(ArticlePageSpeedRunList::class)->forArticle($article), $request),
            // 「携帯：合格しなかった項目」「デスクトップ：合格しなかった項目」パネル：端末ごとの最新の結果の共通の表（最初は区分の順。D-194-04）
            'auditLists' => collect(['mobile' => '携帯', 'desktop' => 'デスクトップ'])->map(fn ($label, $strategy) => [
                'label' => $label,
                'run'   => $pagespeed[$strategy],
                'list'  => new SortableList((array) ($pagespeed[$strategy]?->failed_audits ?? []), $strategy . '_audits', [
                    'category' => fn ($row) => array_search($row['categories'][0] ?? '', array_keys(PageSpeedReportService::AUDIT_CATEGORIES), true),
                    'title'    => fn ($row) => $row['title'] ?? '',
                    'value'    => fn ($row) => $row['display_value'] ?? null,
                    'score'    => fn ($row) => isset($row['score']) ? (float) $row['score'] : null,
                ], ['category', 'asc'], $request),
            ])->all(),
        ]);
    }
}
