<?php

namespace App\Http\Controllers\WordPress;

use App\Http\Controllers\Controller;
use App\Repositories\BlogRepository;
use App\Repositories\SyncRunRepository;
use App\Support\ListPage;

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

    public function index()
    {
        $blog = $this->blogRepository->findSelected();
        abort_if($blog === null, 404, 'ブログが選択されていません。');

        return view('wordpress.sync-runs.index', [
            'blog' => $blog,
            'runs'   => $this->syncRunRepository->paginateForBlog($blog->id, ListPage::PER_PAGE),
            'latest' => $this->syncRunRepository->latestForBlog($blog->id),
        ]);
    }
}
