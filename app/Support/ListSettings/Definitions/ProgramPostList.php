<?php

namespace App\Support\ListSettings\Definitions;

/**
 * アフィリエイト提携先詳細の「記事（投稿）」パネルの一覧（D-160-03）。中身は ProgramArticleList
 */
final class ProgramPostList extends ProgramArticleList
{
    protected function type(): string
    {
        return 'posts';
    }
}
