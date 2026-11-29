<?php

namespace App\Http\Controllers\Categories;

use App\Enums\SuggestionStatus;
use App\Http\Controllers\Concerns\UsesSelectedBlog;
use App\Http\Controllers\Controller;
use App\Models\TopicSuggestion;
use App\Services\Terms\CategoryTreeService;
use App\Support\ListPage;

/**
 * 子カテゴリ案（D-149-02）。URL は /categories/suggestions（カテゴリの管理の /categories の下。D-143-01）。
 * 記事の企画（AI。単位「親カテゴリの、足りない子カテゴリ」）が出した子カテゴリの案のうち、確認待ちのものを、親カテゴリごとに並べる。
 * 今は「確認待ちの子カテゴリの案」パネルだけ（採用・見送りは、記事の企画と同じ送り先 topics.review）。
 * 案に付いている最初の記事の案（以前の AI の出力。D-149-01 で出さなくなった）は、この画面には出さない。
 */
class CategorySuggestionController extends Controller
{
    use UsesSelectedBlog;

    public function __construct(
        protected CategoryTreeService $tree,
    ) {
    }

    public function index()
    {
        $blog = $this->selectedBlog();

        // 並び：親カテゴリはカテゴリ一覧（/categories）と同じ順 → 優先度（高・中・低）→ 作った順
        $order = $this->tree->tree($blog)->pluck('id')->flip();
        $priorities = array_flip(array_keys(TopicSuggestion::PRIORITIES));
        $pending = TopicSuggestion::with('category:id,name')->where('blog_id', $blog->id)
            ->where('type', 'category')->where('status', SuggestionStatus::Pending)
            ->orderBy('id')->get()
            ->sortBy([
                fn ($a, $b) => ($order[$a->category_id] ?? PHP_INT_MAX) <=> ($order[$b->category_id] ?? PHP_INT_MAX),
                fn ($a, $b) => ($priorities[$a->priority] ?? 9) <=> ($priorities[$b->priority] ?? 9),
                fn ($a, $b) => $a->id <=> $b->id,
            ])->values();

        return view('categories.suggestions.index', [
            'pending' => ListPage::of($pending),
        ]);
    }
}
