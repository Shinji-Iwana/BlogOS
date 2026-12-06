<?php

namespace App\Http\Controllers\Topics;

use App\Enums\AiExecutionMethod;
use App\Enums\AiMode;
use App\Enums\SuggestionStatus;
use App\Http\Controllers\Concerns\UsesSelectedBlog;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\TopicSuggestion;
use App\Services\Ai\AiApiPolicy;
use App\Services\Ai\AiException;
use App\Services\Ai\AiRunService;
use App\Services\Topics\TopicPlanningPromptValues;
use App\Support\ListSettings\Definitions\TopicSuggestionList;
use App\Support\ListSettings\ListTable;
use App\Support\QualityProfiles;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * 記事の企画（D-40）：まだ記事にしていない内容の案を AI で出し、人が確認して採用する。
 * AIを使わない手がかり（記事の少ないカテゴリ・記事が合っていない検索語句）も並べる。
 * 画面は記事の案だけを扱う（D-155-03）。足りない子カテゴリの案（単位 categories）は、子カテゴリ案一覧・カテゴリ一覧の「企画」のポップアップが
 * 同じ送り先（store）に送り、確認・登録・見送りは子カテゴリ案一覧・詳細で行う（review は、子カテゴリ案詳細の「見送り」でも使う）。
 * 記事の案は、条件パネル＋一覧パネル（一覧の定義は TopicSuggestionList）でも出す。AI に案を出させるのは、一覧パネルの「企画」のアイコンから開く
 * AI のモードのポップアップ（partials/ai-modal。子カテゴリの企画と同じ形。D-156-02）。
 */
class TopicPlanningController extends Controller
{
    use UsesSelectedBlog;

    public function __construct(
        protected AiRunService $runService,
        protected AiApiPolicy $apiPolicy,
    ) {
    }

    public function index(Request $request)
    {
        $blog = $this->selectedBlog();
        $categories = Category::where('blog_id', $blog->id)->existing()->orderBy('name')->get(['id', 'name', 'slug', 'parent_id']);
        $counts = DB::table('post_categories')->join('posts', 'posts.id', '=', 'post_categories.post_id')
            ->where('posts.status', 'publish')->whereNull('posts.wordpress_deleted_at')
            ->groupBy('post_categories.category_id')->selectRaw('post_categories.category_id, count(*) as c')->pluck('c', 'category_id');

        // 確認待ちの記事の案（子カテゴリの案は、子カテゴリ案一覧で扱う。D-155-03）
        $pending = TopicSuggestion::with('category:id,name')->where('blog_id', $blog->id)->where('type', 'article')
            ->where('status', SuggestionStatus::Pending)->orderBy('category_id')
            ->orderByRaw("field(priority, 'high', 'medium', 'low')")->get();

        return view('topics.index', [
            'blog'       => $blog,
            'categories' => $categories,
            'counts'     => $counts,
            'pending'    => $pending,
            // 記事の案の一覧（条件パネル＋一覧パネル。D-156-01）
            'list'       => new ListTable(app(TopicSuggestionList::class), $request),
            'accepted'   => TopicSuggestion::with('category:id,name')->where('blog_id', $blog->id)->where('type', 'article')
                ->where('status', SuggestionStatus::Accepted)->latest('reviewed_at')->limit(30)->get(),
            // 記事の少ないカテゴリ（子のカテゴリ、または子のないカテゴリで、記事が2件以下）
            'thin'       => $categories->filter(fn ($category) => ($category->parent_id !== null || ! $categories->contains('parent_id', $category->id)) && ($counts[$category->id] ?? 0) <= 2),
            'queries'    => $this->unmatchedQueries($blog->id),
            'kinds'      => TopicPlanningPromptValues::kinds($blog),
            'types'      => QualityProfiles::articleTypes($blog->quality_profile),
            'api'        => [
                'configured' => $this->apiPolicy->isConfigured(),
                'models'     => $this->apiPolicy->models(),
                'defaults'   => $this->apiPolicy->defaults(AiMode::TopicPlanning),
                'webSearch'  => $this->apiPolicy->webSearch(),
            ],
            'method'     => config('blogos.ai.methods.topic_planning', 'api'),
            // 「このカテゴリを企画する」から開いたときのカテゴリ（「企画」のポップアップを、このカテゴリを選んで開く。D-156-02）
            'selected'   => (int) $request->query('category_id'),
            // カテゴリごとの記事種類（D-83-01）
            'matrix'     => app(\App\Services\Topics\ArticleTypeMatrixService::class)->build($blog),
        ]);
    }

    /**
     * 記事案詳細（選択中のブログの記事の案。なければ 404。D-158-01）
     */
    public function show(int $id)
    {
        $blog = $this->selectedBlog();
        $suggestion = TopicSuggestion::with(['category:id,name,parent_id', 'generation:id', 'reviewer:id,name', 'articleDraft:id,title_raw'])
            ->where('blog_id', $blog->id)->where('type', 'article')->find($id);
        abort_if($suggestion === null, 404);

        return view('topics.show', [
            'suggestion' => $suggestion,
            'types'      => QualityProfiles::articleTypes($blog->quality_profile),
            // 収益記事の案：比べる教材と、収益記事へのリンクを置く集客記事（AI が書いた順。D-83-04）
            'materials'  => \App\Models\Material::whereIn('id', (array) $suggestion->material_ids)->get(['id', 'name'])
                ->sortBy(fn ($material) => array_search($material->id, (array) $suggestion->material_ids))->values(),
            'linkPosts'  => \App\Models\Post::whereIn('id', (array) $suggestion->link_post_ids)->get(['id', 'title_raw'])
                ->sortBy(fn ($post) => array_search($post->id, (array) $suggestion->link_post_ids))->values(),
        ]);
    }

    public function store(Request $request)
    {
        $blog = $this->selectedBlog();
        $validated = $request->validate([
            'category_id'      => ['required', 'integer'],
            'unit'             => ['required', Rule::in(array_keys(TopicPlanningPromptValues::UNITS))],
            'notes'            => ['nullable', 'string', 'max:5000'],
            // 記事種類の指定（集客記事の細分類・収益記事。記事の案のときだけ。D-83-04）
            'article_kind'     => ['nullable', Rule::in(array_keys(TopicPlanningPromptValues::kinds($blog)))],
            'execution_method' => ['required', Rule::enum(AiExecutionMethod::class)],
            'model'            => ['nullable', 'string', 'max:100'],
            'reasoning_effort' => ['nullable', 'string', 'max:30'],
            'web_search'       => ['nullable', 'boolean'],
        ]);
        $category = Category::where('blog_id', $blog->id)->existing()->find((int) $validated['category_id']);
        abort_if($category === null, 404);
        $kind = $validated['unit'] === 'articles' ? ($validated['article_kind'] ?? null) : null;

        try {
            $generation = $this->runService->start(AiMode::TopicPlanning, $blog, null, null, array_filter([
                '企画の単位'     => TopicPlanningPromptValues::UNITS[$validated['unit']],
                '企画の単位の値' => $validated['unit'],
                'カテゴリ'       => $category->name,
                'カテゴリの値'   => (string) $category->id,
                '記事種類の指定'     => $kind !== null ? TopicPlanningPromptValues::kinds($blog)[$kind] : null,
                '記事種類の指定の値' => $kind,
                '補足'           => $validated['notes'] ?? null,
            ], fn ($value) => filled($value)), null, $request->user()?->id,
                AiExecutionMethod::from($validated['execution_method']), $validated['model'] ?? null, $validated['reasoning_effort'] ?? null,
                webSearch: (bool) ($validated['web_search'] ?? false));
        } catch (AiException $e) {
            return back()->withErrors(['ai' => $e->getMessage()])->withInput();
        }

        return redirect()->route('ai.generations.show', ['id' => $generation->id]);
    }

    public function review(Request $request, int $id)
    {
        $blog = $this->selectedBlog();
        $suggestion = TopicSuggestion::where('blog_id', $blog->id)->find($id);
        abort_if($suggestion === null, 404);
        $validated = $request->validate(['action' => ['required', Rule::in(['accept', 'reject'])]]);

        $status = $validated['action'] === 'accept' ? SuggestionStatus::Accepted : SuggestionStatus::Rejected;
        $suggestion->update(['status' => $status, 'reviewed_by' => $request->user()?->id, 'reviewed_at' => now()]);

        return back()->with('status', "「{$suggestion->title}」を" . ($status === SuggestionStatus::Accepted ? '採用' : '見送り') . 'にしました。');
    }

    /**
     * 記事が合っていない検索語句（表示されているが、平均掲載順位が20位より下の語句）
     */
    protected function unmatchedQueries(int $blogId)
    {
        $to = Carbon::parse(Carbon::now(config('blogos.display_timezone'))->subDays(2)->toDateString());

        return DB::table('google_search_console_query_daily as q')
            ->leftJoin('posts', 'posts.id', '=', 'q.post_id')
            ->where('q.blog_id', $blogId)->whereBetween('q.date', [$to->copy()->subDays(89)->toDateString(), $to->toDateString()])
            ->groupBy('q.query')
            ->selectRaw('q.query, sum(q.impressions) as impressions, sum(q.clicks) as clicks, sum(q.position * q.impressions) / nullif(sum(q.impressions), 0) as position, max(posts.title_raw) as title')
            ->havingRaw('sum(q.position * q.impressions) / nullif(sum(q.impressions), 0) > 20')
            ->orderByDesc('impressions')->get();
    }
}
