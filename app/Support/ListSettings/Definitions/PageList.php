<?php

namespace App\Support\ListSettings\Definitions;

/**
 * 固定ページ一覧（/articles/pages）の一覧（D-153）。中身は ArticleList
 */
final class PageList extends ArticleList
{
    protected function type(): string
    {
        return 'pages';
    }
}
