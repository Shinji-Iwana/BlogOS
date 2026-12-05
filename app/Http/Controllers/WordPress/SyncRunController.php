<?php

namespace App\Http\Controllers\WordPress;

use App\Http\Controllers\Controller;
use App\Repositories\BlogRepository;
use App\Repositories\SyncRunRepository;
use App\Support\ListSettings\Definitions\SyncRunList;
use App\Support\ListSettings\ListTable;
use Illuminate\Http\Request;

/**
 * WordPressとの同期履歴：同期の記録（sync_runs・sync_run_resources）の画面（WordPress の処理。URL は /wordpress/sync-runs。以前は DB確認画面の /database/sync-runs。D-136-01）。
 */
class SyncRunController extends Controller
{
    public function __construct(
        protected BlogRepository $blogRepository,
        protected SyncRunRepository $syncRunRepository,
    ) {
    }

    /**
     * 条件パネル・一覧パネルは、表示項目の設定で決める（D-153。SyncRunList）
     */
    public function index(Request $request)
    {
        $blog = $this->blogRepository->findSelected();
        abort_if($blog === null, 404, 'ブログが選択されていません。');

        return view('wordpress.sync-runs.index', [
            'blog'   => $blog,
            'list'   => new ListTable(app(SyncRunList::class), $request),
            'latest' => $this->syncRunRepository->latestForBlog($blog->id),
        ]);
    }
}
