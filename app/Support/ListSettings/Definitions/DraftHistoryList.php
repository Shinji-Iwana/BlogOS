<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\ArticleDraft;
use App\Support\ListSettings\ListDefinition;
use App\Support\ListSettings\ListTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * 編集案の画面（/drafts/{id}/edit）の「履歴」パネルの一覧（D-184-03。一覧の画面の履歴パネル HistoryList と同じ形）。
 *
 * 行：この編集案の変更履歴（article_draft_histories）。DB確認の画面でない画面の履歴パネルと同じく、更新日時が直近7日の行だけ（D-162-01）。
 * 一覧パネルと同じく、「検索条件」の表（編集案：#ID・更新日時：a〜b）・全○件・15行を超える分のスクロール・ページ送り・DB と設定（歯車）のアイコンを出す。
 * DB のアイコンは、BlogOS の DB の編集案の変更履歴の一覧を、この編集案と更新日時の条件で開く（全ての履歴は DB確認の画面で見る）。
 * 条件パネル・その下の履歴パネルは出さない（詳細の画面の中のパネルのため）。
 * 項目・並び・変更前／変更後の出し方は、編集案一覧の履歴パネル（HistoryList）と同じ。この編集案の行だけのため、最初の設定に編集案の名前の列は置かず、反映の記録を足す。
 * 設定は編集案一覧の履歴パネルと分ける（キー draft-histories）。
 */
final class DraftHistoryList extends ListDefinition
{
    /** 項目・並び・変更前／変更後の出し方の元（編集案一覧の履歴パネル） */
    protected HistoryList $base;

    /** 開いている編集案（表示項目のポップアップの「更新」では使わない） */
    protected ?ArticleDraft $draft = null;

    public function __construct()
    {
        $this->base = new HistoryList(app(DraftList::class));
    }

    public function forDraft(ArticleDraft $draft): static
    {
        $this->draft = $draft;

        return $this;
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

    public function table(): string
    {
        return $this->base->table();
    }

    public function fixedColumns(): array
    {
        return $this->base->fixedColumns();
    }

    public function filterable(): bool
    {
        return false;
    }

    public function history(): ?array
    {
        return null;
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.' . HistoryList::CHANGED_AT, 'label' => '更新日時'],
            ['key' => 'base.field', 'label' => '項目'],
            ['key' => 'computed.old_value', 'label' => '変更前'],
            ['key' => 'computed.new_value', 'label' => '変更後'],
            ['key' => 'base.source', 'label' => '変更元'],
            ['key' => 'base.wordpress_push_operation_id', 'label' => '反映'],
            ['key' => 'user_id.name', 'label' => '利用者'],
        ];
    }

    /**
     * 行：この編集案の変更履歴の、直近7日の行（D-162-01）
     */
    public function scope(Builder $query, string $alias): void
    {
        $query->where("{$alias}.article_draft_id", $this->draft?->id ?? 0);
        [$from, $to] = $this->recentBounds();
        $query->whereBetween("{$alias}." . HistoryList::CHANGED_AT, [$from, $to]);
    }

    public function defaultSort(): ?array
    {
        return $this->base->defaultSort();
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $this->base->defaultOrder($query, $alias);
    }

    public function computed(): array
    {
        return $this->base->computed();
    }

    /**
     * 「検索条件」の表：編集案（#ID）と、更新日時：a〜b（D-162-01）
     */
    public function fixedConditions(): array
    {
        $recent = $this->base->recent();

        return ($this->draft !== null ? ['編集案' => '#' . $this->draft->id] : []) + [HistoryList::CHANGED_AT_LABEL => $recent['from'] . '〜' . $recent['to']];
    }

    /**
     * DB のアイコン：この編集案（つながる先を選ぶ条件。名前の項目がなければ、この編集案の履歴の ID の集まり）と、更新日時の条件を引き継ぐ
     */
    public function carriedFilters(): array
    {
        $draftId = (string) ($this->draft?->id ?? ListTable::NULL);
        $name = $this->catalog()->nameColumn('article_drafts');
        $draftFilter = $name !== null
            ? ["article_draft_id.{$name}" => [$draftId]]
            : ['base.id' => DB::table($this->table())->where('article_draft_id', $this->draft?->id ?? 0)->orderBy('id')->pluck('id')->map(fn ($id) => (string) $id)->all() ?: [ListTable::NULL]];

        return $draftFilter + ['base.' . HistoryList::CHANGED_AT => $this->base->recent()];
    }

    public function prefix(): string
    {
        return 'dh_';
    }

    public function emptyText(): string
    {
        return '履歴はありません。';
    }

    /**
     * 直近7日の両端（UTC で保存している更新日時の値。HistoryList と同じ）
     *
     * @return array{0: string, 1: string}
     */
    protected function recentBounds(): array
    {
        $recent = $this->base->recent();
        $timezone = config('blogos.display_timezone', 'Asia/Tokyo');

        return [
            \Illuminate\Support\Carbon::parse($recent['from'], $timezone)->startOfDay()->utc()->format('Y-m-d H:i:s'),
            \Illuminate\Support\Carbon::parse($recent['to'], $timezone)->endOfDay()->utc()->format('Y-m-d H:i:s'),
        ];
    }
}
