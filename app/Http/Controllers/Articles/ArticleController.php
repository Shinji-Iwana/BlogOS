<?php

namespace App\Http\Controllers\Articles;

use App\Enums\RelationType;
use App\Http\Controllers\Analytics\AnalyticsController;
use App\Http\Controllers\Concerns\BuildsTopicPlanningModal;
use App\Http\Controllers\Concerns\UsesSelectedBlog;
use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Repositories\ArticleDraftRepository;
use App\Repositories\ArticleEvaluationRepository;
use App\Repositories\ArticleManagementRepository;
use App\Repositories\ArticleRepository;
use App\Repositories\GoogleMetricRepository;
use App\Repositories\MaterialRepository;
use App\Services\PageSpeed\PageSpeedReportService;
use App\Support\ListSettings\Definitions\PageList;
use App\Support\ListSettings\Definitions\PostList;
use App\Support\ListSettings\Definitions\ArticleAiGenerationList;
use App\Support\ListSettings\Definitions\ArticleEvaluationList;
use App\Support\ListSettings\Definitions\ArticleMaterialList;
use App\Support\ListSettings\Definitions\ArticlePageSpeedRunList;
use App\Support\ListSettings\Definitions\ArticlePushOperationList;
use App\Support\ListSettings\Definitions\ArticleRelationList;
use App\Support\ListSettings\ListTable;
use App\Support\SortableList;
use Illuminate\Http\Request;

/**
 * 記事（投稿・固定ページ）の一覧と詳細（業務画面。ARCHITECTURE 17章）。
 *
 * 表示する内容はDBから読む。WordPress APIは呼ばない（D-01-10）。
 */
class ArticleController extends Controller
{
    use UsesSelectedBlog;
    use BuildsTopicPlanningModal;

    public function __construct(
        protected ArticleRepository $articles,
        protected ArticleManagementRepository $managements,
        protected ArticleDraftRepository $drafts,
        protected GoogleMetricRepository $metrics,
        protected ArticleEvaluationRepository $evaluations,
        protected MaterialRepository $materials,
    ) {
    }

    public function index(Request $request, string $type)
    {
        abort_unless(isset(ArticleRepository::TYPES[$type]), 404);
        $blog = $this->selectedBlog();

        // 一覧は表示項目の設定で出す（D-153）。記事の企画のカテゴリごとの記事種類の表から開いたときの category_id・kind は、一覧の定義が読む（D-83-01）
        return view('articles.index', [
            'blog' => $blog,
            'type' => $type,
            'list' => new ListTable(app($type === 'posts' ? PostList::class : PageList::class), $request),
            // 投稿一覧の一覧パネルの「企画」のアイコンから開く、記事の企画のポップアップの値（記事案一覧と共通。D-172-03）
            'planning' => $type === 'posts' ? $this->topicPlanningModal($blog) : null,
        ]);
    }

    public function show(Request $request, string $type, int $id)
    {
        $blog = $this->selectedBlog();
        $article = $this->articles->find($blog->id, $type, $id);
        abort_if($article === null, 404);

        // 関係の登録で選ぶ記事の候補（同じ画面で検索する）
        $relatedKeyword = trim((string) $request->query('related_q', ''));
        $relatedType = $request->query('related_type') === 'pages' ? 'pages' : 'posts';
        $candidates = $relatedKeyword !== '' ? $this->articles->search($blog->id, $relatedType, $relatedKeyword) : collect();

        if ($article instanceof Post) {
            $article->load(['categories.parent', 'tags']);
        }

        $management = $this->managements->findFor($article);

        // Googleの指標（直近28日と、その前の28日）。保存済みのデータから読む
        $column = $article instanceof Post ? 'post_id' : 'page_id';
        [$from, $to] = AnalyticsController::period(28);
        [$previousFrom, $previousTo] = AnalyticsController::period(28, 28);

        $google = $this->metrics->articleSummary($column, $article->id, $from, $to);

        return view('articles.show', [
            'blog'          => $blog,
            'type'          => $type,
            'article'       => $article,
            'isPost'        => $article instanceof Post,
            // 画面の題名（記事のタイトル）の左に出すアイキャッチ（D-188-01）
            'featuredMedia' => $this->articles->featuredMedia($article),
            // 管理情報詳細へのリンク（なければ「管理情報を作る」。D-185-04）
            'management'    => $management,
            'keywords'      => $this->managements->keywordsFor($article),
            // 「記事同士の関係」パネルは、共通の一覧パネル（D-193-01。以前は関係の一覧の列挙）
            'relationList'  => new ListTable(app(ArticleRelationList::class)->forArticle($article), $request),
            'outbound'      => $this->articles->outboundLinks($article),
            'inbound'       => $this->articles->inboundLinks($article),
            'media'         => $this->articles->media($article),
            // 「反映記録」パネルは、共通の一覧パネル（表示項目の設定。D-189-02。以前は新しい50件の列挙）
            'operations'    => new ListTable(app(ArticlePushOperationList::class)->forArticle($article), $request),
            'activeDraft'   => $this->drafts->activeFor($article),
            'relationTypes' => RelationType::cases(),
            // 人が確定した最新の評価を出すための、この記事の評価
            'evaluations'    => $this->evaluations->forArticle($article),
            // 「品質評価」パネルの表は、共通の一覧パネル（D-193-01）
            'evaluationList' => new ListTable(app(ArticleEvaluationList::class)->forArticle($article), $request),
            // 「AI実行履歴」パネル：共通の一覧パネル（D-194-02。以前は「品質評価」パネルの中のリンクの列挙）
            'generationList' => new ListTable(app(ArticleAiGenerationList::class)->forArticle($article), $request),
            'google'         => $google,
            // 「Googleの指標」の検索クエリの表（共通の表。最初はクリックの多い順。D-193-02）
            'queryList'      => new SortableList($google['queries'], 'queries', [
                'query'       => 'query',
                'clicks'      => fn ($row) => (int) $row->clicks,
                'impressions' => fn ($row) => (int) $row->impressions,
                'position'    => fn ($row) => $row->position !== null ? (float) $row->position : null,
            ], ['clicks', 'desc'], $request),
            'googlePrevious' => $this->metrics->articleSummary($column, $article->id, $previousFrom, $previousTo),
            'googlePeriod'   => [$from, $to],
            // その前の28日の期間（Googleの指標の表の列の見出し。D-82-05）
            'googlePreviousPeriod' => [$previousFrom, $previousTo],
            // 押されたアフィリエイトのリンクのプログラムの名前（D-91-07）
            'programNames'   => app(\App\Services\Materials\AffiliateProgramService::class)->programs($blog->id)->map(fn ($program) => $program->name)->all(),
            // 押されたリンクの教材の名前（D-91-08）
            'outboundMaterials' => \App\Models\Material::where('blog_id', $blog->id)->whereIn('id', $google['outbound']->pluck('material_id')->filter()->all())->pluck('name', 'id')->all(),
            // 記事で使っている教材と、最新の見直しの結果（D-30）
            // 「紹介している教材」パネルは、共通の一覧パネル（D-193-01。以前は記事の教材の列挙）
            'materialList'     => new ListTable(app(ArticleMaterialList::class)->forArticle($article), $request),
            'materialReview'   => $this->materials->latestReviewFor($article),
            // ページの速さ（PageSpeed Insights。D-78）：端末ごとの最新の結果と、測定の記録
            'pagespeed'        => $pagespeed = app(PageSpeedReportService::class)->latestForArticle($article),
            // 「PageSpeed Insights測定履歴」パネル：共通の一覧パネル（D-194-03。以前は「ページの速さ」パネルの中のたたんだ表）
            'pagespeedRunList' => new ListTable(app(ArticlePageSpeedRunList::class)->forArticle($article), $request),
            // 「携帯：合格しなかった項目」「デスクトップ：合格しなかった項目」パネル：端末ごとの最新の結果の共通の表（最初は区分の順。D-194-04。以前は「ページの速さ」パネルの中のたたんだ列挙）
            'auditLists'       => collect(['mobile' => '携帯', 'desktop' => 'デスクトップ'])->map(fn ($label, $strategy) => [
                'label' => $label,
                'run'   => $pagespeed[$strategy],
                'list'  => new SortableList((array) ($pagespeed[$strategy]?->failed_audits ?? []), $strategy . '_audits', [
                    'category' => fn ($row) => array_search($row['categories'][0] ?? '', array_keys(PageSpeedReportService::AUDIT_CATEGORIES), true),
                    'title'    => fn ($row) => $row['title'] ?? '',
                    'value'    => fn ($row) => $row['display_value'] ?? null,
                    'score'    => fn ($row) => isset($row['score']) ? (float) $row['score'] : null,
                ], ['category', 'asc'], $request),
            ])->all(),
            'relatedQuery'  => $relatedKeyword,
            'relatedType'   => $relatedType,
            'candidates'    => $candidates,
        ]);
    }

}
