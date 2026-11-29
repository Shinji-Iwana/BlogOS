<?php

namespace App\Http\Controllers\Blogs;

use App\Http\Controllers\Controller;
use App\Repositories\BlogHistoryRepository;
use App\Repositories\BlogRepository;
use App\Repositories\SyncRunRepository;
use App\Support\ListPage;

/**
 * ブログ情報の同期履歴（ブログの処理。URL は /blogs/histories。以前は DB確認画面の /database/blog-history-list。D-63-16・D-136-01）。
 *
 * blogs（BlogOS側の情報）の履歴と、blog_settings（WordPressのサイト設定）の履歴を表示する。
 */
class BlogHistoryListController extends Controller
{
    public function __construct(
        protected BlogHistoryRepository $blogHistoryRepository
    ) {
    }

    public function index(BlogRepository $blogs, SyncRunRepository $syncRuns)
    {
        // 2つの表は、別々にページを送る（ページの番号の名前を分ける）
        return view('blogs.histories', [
            'histories'        => $this->blogHistoryRepository->paginate(ListPage::PER_PAGE, 'page')->withQueryString(),
            'settingHistories' => $this->blogHistoryRepository->paginateSettingHistories(ListPage::PER_PAGE, 'settings_page')->withQueryString(),
            // サイト設定は、WordPress との同期で取り込む（選択中のブログの最後の同期）
            'latestSync'       => ($blog = $blogs->findSelected()) ? $syncRuns->latestForBlog($blog->id) : null,
        ]);
    }
}
