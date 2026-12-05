<?php

namespace App\Http\Controllers\Blogs;

use App\Http\Controllers\Controller;
use App\Repositories\BlogRepository;
use App\Repositories\SyncRunRepository;
use App\Support\ListSettings\Definitions\BlogHistoryList;
use App\Support\ListSettings\Definitions\BlogSettingHistoryList;
use App\Support\ListSettings\ListTable;
use Illuminate\Http\Request;

/**
 * ブログ情報の同期履歴（ブログの処理。URL は /blogs/histories。以前は DB確認画面の /database/blog-history-list。D-63-16・D-136-01）。
 *
 * blogs（BlogOS側の情報）の履歴と、blog_settings（WordPressのサイト設定）の履歴を表示する。
 */
class BlogHistoryListController extends Controller
{
    /**
     * 2つの一覧は、一覧ごとに表示項目を設定し、条件パネル・ページも分ける（D-153。②。サイト設定の一覧の URL の引数は settings_ で始める）
     */
    public function index(Request $request, BlogRepository $blogs, SyncRunRepository $syncRuns)
    {
        return view('blogs.histories', [
            'list'             => new ListTable(app(BlogHistoryList::class), $request),
            'settingList'      => new ListTable(app(BlogSettingHistoryList::class), $request),
            // サイト設定は、WordPress との同期で取り込む（選択中のブログの最後の同期）
            'latestSync'       => ($blog = $blogs->findSelected()) ? $syncRuns->latestForBlog($blog->id) : null,
        ]);
    }
}
