<?php

namespace App\Support\ListSettings\Definitions;

/**
 * アフィリエイト提携先詳細の「記事（固定ページ）」パネルの一覧（D-160-03）。中身は ProgramArticleList
 */
final class ProgramPageList extends ProgramArticleList
{
    protected function type(): string
    {
        return 'pages';
    }
}
