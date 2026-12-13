<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\ArticleManagement;
use App\Support\ListSettings\ListDefinition;

/**
 * 管理情報詳細（/articles/managements/{id}）の「履歴」パネルの一覧（D-185-03。詳細の画面の履歴パネル DetailHistoryList の形）。
 *
 * 行：この管理情報の変更履歴（article_management_histories。キーワード・記事同士の関係の変更も keywords・relations として入る）の、更新日時が直近7日の行（D-162-01）。
 * 以前の記事の詳細の「管理情報の変更履歴」パネル（全件。項目・変更前・変更後・日時）の代わり。全ての履歴は、DB のアイコンで開く DB確認の一覧で見る。
 * 設定は管理情報一覧の履歴パネルと分ける（キー management-histories）。
 */
final class ManagementHistoryList extends DetailHistoryList
{
    protected function parentDefinition(): ListDefinition
    {
        return app(ManagementList::class);
    }

    protected function recordLabel(): string
    {
        return '管理情報';
    }

    public function forManagement(ArticleManagement $management): static
    {
        return $this->forRecord($management);
    }

    public function key(): string
    {
        return 'management-histories';
    }

    /**
     * 表示項目のポップアップの題名は「画面名＋パネル名＋表示項目」（管理情報詳細履歴表示項目。管理情報一覧の「管理情報履歴表示項目」と分ける）
     */
    public function title(): string
    {
        return '管理情報詳細履歴';
    }

    public function prefix(): string
    {
        return 'mh_';
    }
}
