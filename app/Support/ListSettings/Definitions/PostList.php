<?php

namespace App\Support\ListSettings\Definitions;

/**
 * 投稿一覧（/articles/posts）の一覧（D-153）。中身は ArticleList
 */
final class PostList extends ArticleList
{
    protected function type(): string
    {
        return 'posts';
    }
}
