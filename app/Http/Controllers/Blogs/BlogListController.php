<?php

namespace App\Http\Controllers\Blogs;

use App\Support\ListPage;
use App\Http\Controllers\Controller;
use App\Repositories\BlogRepository;

class BlogListController extends Controller
{
    public function __construct(
        protected BlogRepository $blogRepository
    ) {
    }

    public function index()
    {
        $blogs = $this->blogRepository->getAll();

        return view('blogs.index', [
            'blogs' => ListPage::of($blogs),
            'total' => $blogs->count(),
        ]);
    }
}
