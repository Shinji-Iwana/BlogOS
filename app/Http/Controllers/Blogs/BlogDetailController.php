<?php

namespace App\Http\Controllers\Blogs;

use App\Http\Controllers\Controller;
use App\Repositories\BlogCredentialRepository;
use App\Repositories\BlogRepository;
use App\Repositories\BlogSettingRepository;

/**
 * ブログ詳細（ブログの処理。URL は /blogs/{id}。以前は DB確認画面の /database/blog-detail/{id}。D-136-01）。
 */
class BlogDetailController extends Controller
{
    public function __construct(
        protected BlogRepository $blogRepository,
        protected BlogSettingRepository $blogSettingRepository,
        protected BlogCredentialRepository $blogCredentialRepository
    ) {
    }

    public function show(int $id)
    {
        $blog = $this->blogRepository->findById($id);

        return view('blogs.show', [
            'blog'       => $blog,
            'settings'   => $blog ? $this->blogSettingRepository->getForBlog($blog->id) : collect(),
            'credential' => $blog ? $this->blogCredentialRepository->findForBlog($blog->id) : null,
        ]);
    }
}
