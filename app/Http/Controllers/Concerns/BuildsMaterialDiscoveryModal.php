<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\AiMode;
use App\Models\Blog;
use App\Models\Category;
use App\Services\Ai\AiApiPolicy;
use App\Clients\Rakuten\RakutenBooksClient;

/**
 * 教材の「企画」のポップアップ（partials/ai-modal ＋ materials/partials/discovery-fields。AI で新しい教材の候補を探す）に渡す値（D-172-01）。
 * 教材一覧の一覧パネルと、教材案一覧の「新しい教材の候補」パネルの題名の行の AI（OpenAI）のアイコン「企画」から、同じポップアップを開く。
 * 以前は画面「AIで新しい教材の候補を探す」（/materials/discover）だった。
 */
trait BuildsMaterialDiscoveryModal
{
    /**
     * @return array{discoveryCategories: \Illuminate\Support\Collection, discoveryApi: array<string, mixed>, discoveryMethod: string, rakuten: bool}
     */
    protected function materialDiscoveryModal(Blog $blog): array
    {
        $apiPolicy = app(AiApiPolicy::class);

        return [
            'discoveryCategories' => Category::where('blog_id', $blog->id)->whereNull('wordpress_deleted_at')->withCount('posts')->orderBy('name')->get(['id', 'name', 'parent_id']),
            'discoveryApi'        => [
                'configured' => $apiPolicy->isConfigured(),
                'models'     => $apiPolicy->models(),
                'defaults'   => $apiPolicy->defaults(AiMode::MaterialDiscovery),
                'webSearch'  => $apiPolicy->webSearch(),
            ],
            'discoveryMethod'     => config('blogos.ai.methods.material_discovery', 'api'),
            'rakuten'             => RakutenBooksClient::fromConfig()->isConfigured(),
        ];
    }
}
