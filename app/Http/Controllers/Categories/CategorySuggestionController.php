<?php

namespace App\Http\Controllers\Categories;

use App\Enums\AiMode;
use App\Enums\SuggestionStatus;
use App\Http\Controllers\Concerns\UsesSelectedBlog;
use App\Http\Controllers\Controller;
use App\Models\TopicSuggestion;
use App\Services\Ai\AiApiPolicy;
use App\Services\Terms\CategoryTreeService;
use App\Support\ListPage;

/**
 * 子カテゴリ案（D-149-02）。URL は /categories/suggestions（カテゴリの管理の /categories の下。D-143-01）。
 * 記事の企画（AI。単位「親カテゴリの、足りない子カテゴリ」）が出した子カテゴリの案のうち、確認待ちのものを、親カテゴリごとに並べる。
 * 今は「確認待ちの子カテゴリの案」パネルだけ。「登録」は、カテゴリ一覧の＋と同じカテゴリのポップアップ（新規のモード）を、案の親カテゴリ・名前・スラッグ・範囲（説明）を入れて開き、
 * categories.store で WordPress にカテゴリを作って、案を「採用」にする（D-152-01・D-152-02）。「見送り」は、記事の企画と同じ送り先 topics.review。
 * パネルの題名の行の AI（OpenAI）のアイコン「企画」から、AI のモードのポップアップ（partials/ai-modal）を開き、
 * 記事の企画と同じ送り先（topics.store。単位は「親カテゴリの、足りない子カテゴリ」）で AI に案を出させる（D-150-02）。
 * 案に付いている最初の記事の案（以前の AI の出力。D-149-01 で出さなくなった）は、この画面には出さない。
 */
class CategorySuggestionController extends Controller
{
    use UsesSelectedBlog;

    public function __construct(
        protected CategoryTreeService $tree,
        protected AiApiPolicy $apiPolicy,
    ) {
    }

    public function index()
    {
        $blog = $this->selectedBlog();
        $tree = $this->tree->tree($blog);

        // 並び：親カテゴリはカテゴリ一覧（/categories）と同じ順 → 優先度（高・中・低）→ 作った順
        $order = $tree->pluck('id')->flip();
        $priorities = array_flip(array_keys(TopicSuggestion::PRIORITIES));
        $pending = TopicSuggestion::with('category:id,name,wordpress_id')->where('blog_id', $blog->id)
            ->where('type', 'category')->where('status', SuggestionStatus::Pending)
            ->orderBy('id')->get()
            ->sortBy([
                fn ($a, $b) => ($order[$a->category_id] ?? PHP_INT_MAX) <=> ($order[$b->category_id] ?? PHP_INT_MAX),
                fn ($a, $b) => ($priorities[$a->priority] ?? 9) <=> ($priorities[$b->priority] ?? 9),
                fn ($a, $b) => $a->id <=> $b->id,
            ])->values();

        // 「企画」のポップアップの親カテゴリ（カテゴリ一覧と同じ順。子カテゴリの数を付ける）
        $planningParents = $tree->whereNull('parent_id')->values();
        foreach ($planningParents as $parent) {
            $parent->children_count = $tree->where('parent_id', $parent->id)->count();
        }

        return view('categories.suggestions.index', [
            'pending'         => ListPage::of($pending),
            'planningParents' => $planningParents,
            // 「登録」のポップアップの親カテゴリの選択肢（カテゴリ一覧の＋と同じ。D-152-01）
            'parents'         => $this->tree->parentOptions($blog),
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
}
