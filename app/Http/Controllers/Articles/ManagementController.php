<?php

namespace App\Http\Controllers\Articles;

use App\Enums\ChangeSource;
use App\Enums\KeywordType;
use App\Enums\WorkStatus;
use App\Http\Controllers\Concerns\UsesSelectedBlog;
use App\Http\Controllers\Controller;
use App\Repositories\ArticleManagementRepository;
use App\Repositories\ArticleRepository;
use App\Support\ListSettings\Definitions\ManagementHistoryList;
use App\Support\ListSettings\Definitions\ManagementList;
use App\Support\ListSettings\ListTable;
use App\Support\QualityProfiles;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * 管理情報一覧・管理情報詳細と、管理情報の更新（D-185。BLOGOS_DATABASE.md 9-2〜9-3、D-08-02〜D-08-03）。
 *
 * 以前は、記事の詳細の「管理情報」パネルのフォームで更新し、「管理情報の変更履歴」パネルで履歴を見た（ArticleManagementController::update）。
 * 今は、管理情報詳細の「詳細」パネルの編集のアイコンのポップアップで更新し、「履歴」パネルで履歴を見る。記事の詳細には、管理情報詳細へのリンクを置く。
 * 管理情報の行がない記事は、記事の詳細の「管理情報を作る」で行を作ってから、管理情報詳細で入れる（D-185-04）。
 */
class ManagementController extends Controller
{
    use UsesSelectedBlog;

    public function __construct(
        protected ArticleRepository $articles,
        protected ArticleManagementRepository $managements,
    ) {
    }

    /**
     * 管理情報一覧（条件パネル・一覧パネル・履歴パネル。一覧の定義は ManagementList）
     */
    public function index(Request $request)
    {
        $this->selectedBlog();

        return view('articles.managements.index', [
            'list' => new ListTable(app(ManagementList::class), $request),
        ]);
    }

    /**
     * 管理情報詳細（「詳細」パネルと、編集のポップアップ・「履歴」パネル）
     */
    public function show(Request $request, int $id)
    {
        $blog = $this->selectedBlog();
        $management = $this->managements->findInBlog($blog->id, $id);
        abort_if($management === null, 404);
        $article = $management->post ?? $management->page;
        abort_if($article === null, 404);

        $keywords = $this->managements->keywordsFor($article);

        return view('articles.managements.show', [
            'management'   => $management,
            'article'      => $article,
            'type'         => $management->post ? 'posts' : 'pages',
            'mainKeyword'  => $keywords->firstWhere('keyword_type', KeywordType::Main)?->keyword,
            'subKeywords'  => $keywords->where('keyword_type', KeywordType::Sub)->pluck('keyword')->values()->all(),
            'articleTypes' => QualityProfiles::articleTypes($blog->quality_profile),
            'workStatuses' => WorkStatus::cases(),
            'historyList'  => new ListTable(app(ManagementHistoryList::class)->forManagement($management), $request),
        ]);
    }

    /**
     * 管理情報を更新する（管理情報詳細の編集のポップアップ。以前の記事の詳細の「管理情報を保存する」と同じ項目）
     */
    public function update(Request $request, int $id)
    {
        $blog = $this->selectedBlog();
        $management = $this->managements->findInBlog($blog->id, $id);
        abort_if($management === null, 404);
        $article = $management->post ?? $management->page;
        abort_if($article === null, 404);

        // 記事種類・細分類は、ブログ別の定義がある場合はその値だけを受け付ける（D-08-02）
        $definitions = QualityProfiles::articleTypes($blog->quality_profile);
        $typeRule = $definitions['types'] !== [] ? Rule::in(array_keys($definitions['types'])) : 'max:50';
        $subtypeRule = $definitions['subtypes'] !== [] ? Rule::in(array_keys($definitions['subtypes'])) : 'max:50';

        $validated = $request->validate([
            'article_type'       => ['nullable', 'string', $typeRule],
            'article_subtype'    => ['nullable', 'string', $subtypeRule],
            'main_search_intent' => ['nullable', 'string', 'max:2000'],
            'sub_search_intents' => ['nullable', 'string', 'max:5000'],
            'target_versions'    => ['nullable', 'string', 'max:1000'],
            'work_status'        => ['required', Rule::enum(WorkStatus::class)],
            'memo'               => ['nullable', 'string', 'max:10000'],
            'main_keyword'       => ['nullable', 'string', 'max:191'],
            'sub_keywords'       => ['nullable', 'string', 'max:5000'],
        ]);

        $this->managements->save(
            $article,
            [
                'article_type'       => $validated['article_type'] ?? null,
                'article_subtype'    => $validated['article_subtype'] ?? null,
                'main_search_intent' => $validated['main_search_intent'] ?? null,
                'sub_search_intents' => $this->lines($validated['sub_search_intents'] ?? null) ?: null,
                'target_versions'    => $validated['target_versions'] ?? null,
                'work_status'        => WorkStatus::from($validated['work_status']),
                'memo'               => $validated['memo'] ?? null,
            ],
            $validated['main_keyword'] ?? null,
            $this->lines($validated['sub_keywords'] ?? null),
            ChangeSource::BlogosManual,
            $request->user()?->id
        );

        return redirect()->route('managements.show', ['id' => $management->id])->with('status', '管理情報を更新しました。');
    }

    /**
     * 記事の管理情報の行を作り、管理情報詳細を開く（記事の詳細の「管理情報を作る」。行があれば、そのまま開く。D-185-04）
     */
    public function store(Request $request, string $type, int $id)
    {
        $blog = $this->selectedBlog();
        $article = $this->articles->find($blog->id, $type, $id);
        abort_if($article === null, 404);

        $existing = $this->managements->findFor($article);
        $management = $existing ?? $this->managements->createFor($article, $request->user()?->id);

        return redirect()->route('managements.show', ['id' => $management->id])
            ->with('status', $existing ? null : '管理情報を作りました。「詳細」パネルの編集のアイコンから入れてください。');
    }

    /**
     * 1行に1つずつ入力された値の一覧
     *
     * @return array<int, string>
     */
    protected function lines(?string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $text)), fn ($line) => $line !== ''));
    }
}
