<?php

namespace App\Http\Controllers\Categories;

use App\Enums\AiMode;
use App\Http\Controllers\Concerns\UsesSelectedBlog;
use App\Http\Controllers\Controller;
use App\Models\TopicSuggestion;
use App\Services\Ai\AiApiPolicy;
use App\Services\Terms\CategoryTreeService;
use App\Support\ListSettings\Definitions\CategorySuggestionList;
use App\Support\ListSettings\ListTable;
use Illuminate\Http\Request;

/**
 * 子カテゴリ案一覧と子カテゴリ案詳細（D-149-02・D-154-03）。URL は /categories/suggestions・/categories/suggestions/{id}（カテゴリの管理の /categories の下。D-143-01）。
 * 記事の企画（AI。単位「親カテゴリの、足りない子カテゴリ」）が出した子カテゴリの案を扱う。
 *
 * 一覧：一覧の共通ルール（条件パネル＋一覧パネル。表は表示項目の設定。一覧の定義は CategorySuggestionList）。最初は確認待ちの案だけ。
 *   案の表（topic_suggestions）には変更履歴のテーブルがないため、変更履歴パネルは出ない。「登録」「見送り」は一覧には出さない。
 *   一覧パネルの題名の行の AI（OpenAI）のアイコン「企画」から、AI のモードのポップアップ（partials/ai-modal）を開き、
 *   記事の企画と同じ送り先（topics.store。単位は「親カテゴリの、足りない子カテゴリ」）で AI に案を出させる（D-150-02）。
 * 詳細：「詳細」パネルに案の内容を項目名と値の表で出し、パネルの中の表の下の右端に「登録」「見送り」（確認待ちのときだけ）。
 *   「登録」は、カテゴリ一覧の＋と同じカテゴリのポップアップ（新規のモード）を、案の親カテゴリ・名前・スラッグ・範囲（説明）を入れて開き、
 *   categories.store で WordPress にカテゴリを作って、案を「採用」にする（D-152-01・D-152-02）。「見送り」は、記事の企画と同じ送り先 topics.review。
 * 案に付いている最初の記事の案（以前の AI の出力。D-149-01 で出さなくなった）は、どちらの画面にも出さない。
 */
class CategorySuggestionController extends Controller
{
    use UsesSelectedBlog;

    public function __construct(
        protected CategoryTreeService $tree,
        protected AiApiPolicy $apiPolicy,
    ) {
    }

    public function index(Request $request)
    {
        $blog = $this->selectedBlog();
        $tree = $this->tree->tree($blog);

        // 「企画」のポップアップの親カテゴリ（カテゴリ一覧と同じ順。子カテゴリの数を付ける）
        $planningParents = $tree->whereNull('parent_id')->values();
        foreach ($planningParents as $parent) {
            $parent->children_count = $tree->where('parent_id', $parent->id)->count();
        }

        return view('categories.suggestions.index', [
            'list'            => new ListTable(app(CategorySuggestionList::class), $request),
            'planningParents' => $planningParents,
            // 「企画」のポップアップの実行方式（記事の企画と同じ。D-150-02）
            'api'             => [
                'configured' => $this->apiPolicy->isConfigured(),
                'models'     => $this->apiPolicy->models(),
                'defaults'   => $this->apiPolicy->defaults(AiMode::TopicPlanning),
                'webSearch'  => $this->apiPolicy->webSearch(),
            ],
            'method'          => config('blogos.ai.methods.topic_planning', 'api'),
        ]);
    }

    /**
     * 子カテゴリ案詳細（選択中のブログの子カテゴリの案。なければ 404）
     */
    public function show(int $id)
    {
        $blog = $this->selectedBlog();
        $suggestion = TopicSuggestion::with(['category:id,name,wordpress_id,parent_id', 'generation:id', 'reviewer:id,name'])
            ->where('blog_id', $blog->id)->where('type', 'category')->find($id);
        abort_if($suggestion === null, 404);

        return view('categories.suggestions.show', [
            'suggestion' => $suggestion,
            // 「登録」のポップアップの親カテゴリの選択肢（カテゴリ一覧の＋と同じ。D-152-01）
            'parents'    => $this->tree->parentOptions($blog),
        ]);
    }
}
