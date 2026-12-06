<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\AiMode;
use App\Models\Blog;
use App\Services\Ai\AiApiPolicy;
use App\Services\Terms\CategoryTreeService;

/**
 * 子カテゴリの「企画」のポップアップ（partials/ai-modal ＋ categories/suggestions/partials/planning-fields）に渡す値（D-150-02・D-155-02）。
 * カテゴリ一覧と子カテゴリ案一覧の一覧パネルの題名の行の AI（OpenAI）のアイコン「企画」から、同じポップアップを開く。
 */
trait BuildsCategoryPlanningModal
{
    /**
     * @return array{planningParents: \Illuminate\Support\Collection, api: array<string, mixed>, method: string}
     */
    protected function categoryPlanningModal(Blog $blog): array
    {
        $tree = app(CategoryTreeService::class)->tree($blog);
        $apiPolicy = app(AiApiPolicy::class);

        // 親カテゴリ（カテゴリ一覧と同じ順。子カテゴリの数を付ける）
        $planningParents = $tree->whereNull('parent_id')->values();
        foreach ($planningParents as $parent) {
            $parent->children_count = $tree->where('parent_id', $parent->id)->count();
        }

        return [
            'planningParents' => $planningParents,
            // 実行方式（記事の企画と同じ。D-150-02）
            'api'             => [
                'configured' => $apiPolicy->isConfigured(),
                'models'     => $apiPolicy->models(),
                'defaults'   => $apiPolicy->defaults(AiMode::TopicPlanning),
                'webSearch'  => $apiPolicy->webSearch(),
            ],
            'method'          => config('blogos.ai.methods.topic_planning', 'api'),
        ];
    }
}
