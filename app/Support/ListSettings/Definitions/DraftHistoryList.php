<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\ArticleDraft;
use App\Support\ListSettings\ListDefinition;

/**
 * 編集案の画面（/drafts/{id}/edit）の「履歴」パネルの一覧（D-184-03。詳細の画面の履歴パネル DetailHistoryList の形。D-185-03）。
 *
 * 行：この編集案の変更履歴（article_draft_histories）の、更新日時が直近7日の行（D-162-01）。
 * 項目・並び・変更前／変更後の出し方は、編集案一覧の履歴パネル（HistoryList）と同じ。最初の設定に、反映の記録を足す。
 * 設定は編集案一覧の履歴パネルと分ける（キー draft-histories）。
 */
final class DraftHistoryList extends DetailHistoryList
{
    protected function parentDefinition(): ListDefinition
    {
        return app(DraftList::class);
    }

    protected function recordLabel(): string
    {
        return '編集案';
    }

    public function forDraft(ArticleDraft $draft): static
    {
        return $this->forRecord($draft);
    }

    public function key(): string
    {
        return 'draft-histories';
    }

    /**
     * 表示項目のポップアップの題名は「画面名＋パネル名＋表示項目」（編集案詳細履歴表示項目。編集案一覧の「編集案履歴表示項目」と分ける）
     */
    public function title(): string
    {
        return '編集案詳細履歴';
    }

    protected function extraDefaults(): array
    {
        return [['key' => 'base.wordpress_push_operation_id', 'label' => '反映']];
    }

    public function prefix(): string
    {
        return 'dh_';
    }
}
