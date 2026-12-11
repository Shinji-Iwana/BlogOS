<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesSelectedBlog;
use App\Models\WordPressComponent;
use App\Services\WordPressApi\ApiInspectionService;
use App\Support\SortableList;

/**
 * WordPress 本体・プラグイン・テーマの更新（D-38）。確認だけで、更新は WordPress の管理画面で行う。
 */
class WordPressUpdateController extends Controller
{
    use UsesSelectedBlog;

    public function index()
    {
        $blog = $this->selectedBlog();
        $components = WordPressComponent::where('blog_id', $blog->id)->orderByRaw("field(type, 'core', 'plugin', 'theme')")->orderBy('name')->get();

        // 本体・プラグイン・テーマの表（パネルごと）。最初は名前の順（見出し「名前」に ↑）。見出しで並べ替え（D-177-01）
        $componentLists = [];
        foreach (array_keys(WordPressComponent::TYPE_LABELS) as $type) {
            $componentLists[$type] = new SortableList($components->where('type', $type), $type, [
                'name'      => 'name',
                'status'    => 'status',
                'installed' => 'installed_version',
                'latest'    => 'latest_version',
                'php'       => 'requires_php',
            ], ['name', 'asc']);
        }
        // パネル「API」の表。最初は決まった並び（API Root・Settings・投稿 …。見出し「名前」に ↑。名前の ↑ ↓ はこの並び）
        $endpoints = collect(ApiInspectionService::RESOURCES)->map(fn ($definition, $key) => $definition + ['key' => $key])->values();
        $apiList = new SortableList($endpoints, 'endpoints', [
            'name' => fn ($row) => $endpoints->search($row),
            'path' => 'endpoint',
        ], ['name', 'asc']);

        return view('wordpress-updates.index', [
            'blog'       => $blog,
            'components' => $components,
            'componentLists' => $componentLists,
            'apiList'    => $apiList,
            'checkedAt'  => $components->max('checked_at'),
            // 最後の確認（定期実行・即時実行の「WordPressの更新確認」の、一番新しい実行）
            'latestRun'  => \App\Models\ScheduledTaskRun::where('task_key', 'wordpress:check-updates')->latest('started_at')->latest('id')->first(),
            'adminUrl'   => rtrim($blog->home, '/') . '/wp-admin/update-core.php',
        ]);
    }

}
