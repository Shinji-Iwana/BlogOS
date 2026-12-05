<?php

namespace App\Http\Controllers\Blogs;

use App\Http\Controllers\Controller;
use App\Repositories\BlogRepository;
use App\Support\ListSettings\Definitions\BlogList;
use App\Support\ListSettings\ListTable;
use Illuminate\Http\Request;

class BlogListController extends Controller
{
    public function __construct(
        protected BlogRepository $blogRepository
    ) {
    }

    /**
     * 条件パネル・一覧パネルは、表示項目の設定で決める（D-153。BlogList）
     */
    public function index(Request $request)
    {
        return view('blogs.index', [
            'list'  => new ListTable(app(BlogList::class), $request),
            'total' => $this->blogRepository->getAll()->count(),
        ]);
    }
}
