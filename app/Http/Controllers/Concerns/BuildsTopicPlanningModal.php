<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\AiMode;
use App\Models\Blog;
use App\Models\Category;
use App\Services\Ai\AiApiPolicy;
use App\Services\Topics\TopicPlanningPromptValues;
use Illuminate\Support\Facades\DB;

/**
 * 記事の「企画」のポップアップ（topics/partials/planning-modal。partials/ai-modal ＋ topics/partials/planning-fields）に渡す値（D-156-02・D-172-03）。
 * 記事案一覧と投稿一覧の一覧パネルの題名の行の AI（OpenAI）のアイコン「企画」から、同じポップアップを開く。
 */
trait BuildsTopicPlanningModal
{
    /**
     * @return array{categories: \Illuminate\Support\Collection, counts: \Illuminate\Support\Collection, kinds: array<string, string>, api: array<string, mixed>, method: string}
     */
    protected function topicPlanningModal(Blog $blog): array
    {
        $apiPolicy = app(AiApiPolicy::class);

        return [
            'categories' => Category::where('blog_id', $blog->id)->existing()->orderBy('name')->get(['id', 'name', 'slug', 'parent_id']),
            // カテゴリごとの公開中の記事の数
            'counts'     => DB::table('post_categories')->join('posts', 'posts.id', '=', 'post_categories.post_id')
                ->where('posts.status', 'publish')->whereNull('posts.wordpress_deleted_at')
                ->groupBy('post_categories.category_id')->selectRaw('post_categories.category_id, count(*) as c')->pluck('c', 'category_id'),
            'kinds'      => TopicPlanningPromptValues::kinds($blog),
            'api'        => [
                'configured' => $apiPolicy->isConfigured(),
                'models'     => $apiPolicy->models(),
                'defaults'   => $apiPolicy->defaults(AiMode::TopicPlanning),
                'webSearch'  => $apiPolicy->webSearch(),
            ],
            'method'     => config('blogos.ai.methods.topic_planning', 'api'),
        ];
    }
}
