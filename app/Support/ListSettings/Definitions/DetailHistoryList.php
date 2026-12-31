<?php

namespace App\Support\ListSettings\Definitions;

use App\Support\DisplayTime;
use App\Support\ListSettings\ListDefinition;
use App\Support\ListSettings\ListTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 詳細の画面の「履歴」パネルの一覧（1つの行の変更履歴。一覧の画面の履歴パネル HistoryList と同じ形。D-184-03・D-185-03）。
 *
 * 行：開いている行（$record）の変更履歴。DB確認の画面でない画面の履歴パネルと同じく、更新日時が直近7日の行だけ（D-162-01）。
 * 一覧パネルと同じく、「検索条件」の表（（名前）：#ID・更新日時：a〜b）・全○件・15行を超える分のスクロール・ページ送り・DB と設定（歯車）のアイコンを出す。
 * DB のアイコンは、BlogOS の DB の変更履歴の一覧を、この行と更新日時の条件で開く（全ての履歴は DB確認の画面で見る）。
 * 条件パネル・その下の履歴パネルは出さない（詳細の画面の中のパネルのため）。
 * 項目・並び・変更前／変更後の出し方は、元の一覧の履歴パネル（HistoryList）と同じ。この行だけのため、最初の設定に元の行の名前の列は置かない。
 * 設定は、元の一覧の履歴パネルと分ける（キーは画面ごと）。
 */
abstract class DetailHistoryList extends ListDefinition
{
    /** 項目・並び・変更前／変更後の出し方の元（元の一覧の履歴パネル） */
    protected HistoryList $base;

    /** 元の一覧 */
    protected ListDefinition $parent;

    /** 開いている行（表示項目のポップアップの「更新」では使わない） */
    protected ?Model $record = null;

    public function __construct()
    {
        $this->parent = $this->parentDefinition();
        $this->base = new HistoryList($this->parent);
    }

    /**
     * 元の一覧（変更履歴のテーブルを持つ一覧）
     */
    abstract protected function parentDefinition(): ListDefinition;

    /**
     * 「検索条件」の表の、開いている行の見出し（例：編集案）
     */
    abstract protected function recordLabel(): string;

    /**
     * 最初の設定の、変更元と利用者の間に足す項目（例：編集案の反映の記録）
     *
     * @return list<array{key: string, label?: string|null, search?: bool}>
     */
    protected function extraDefaults(): array
    {
        return [];
    }

    public function forRecord(Model $record): static
    {
        $this->record = $record;

        return $this;
    }

    /**
     * 変更履歴の、元の行を指す列（例：article_draft_id）
     */
    protected function foreign(): string
    {
        return $this->parent->history()[1];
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
            ...$this->extraDefaults(),
            ['key' => 'user_id.name', 'label' => '利用者'],
        ];
    }

    /**
     * 行：開いている行の変更履歴の、直近7日の行（D-162-01）
     */
    public function scope(Builder $query, string $alias): void
    {
        $query->where("{$alias}.{$this->foreign()}", $this->record?->getKey() ?? 0);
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
     * 「検索条件」の表：開いている行（#ID）と、更新日時：a〜b（D-162-01）
     */
    public function fixedConditions(): array
    {
        $recent = $this->base->recent();

        return ($this->record !== null ? [$this->recordLabel() => '#' . $this->record->getKey()] : []) + [HistoryList::CHANGED_AT_LABEL => DisplayTime::dateRange($recent['from'], $recent['to'])];
    }

    /**
     * DB のアイコン：開いている行（つながる先を選ぶ条件。名前の項目がなければ、この行の履歴の ID の集まり）と、更新日時の条件を引き継ぐ
     */
    public function carriedFilters(): array
    {
        $foreign = $this->foreign();
        $recordId = $this->record?->getKey();
        $name = $this->catalog()->nameColumn($this->parent->table());
        $recordFilter = $name !== null
            ? ["{$foreign}.{$name}" => [(string) ($recordId ?? ListTable::NULL)]]
            : ['base.id' => DB::table($this->table())->where($foreign, $recordId ?? 0)->orderBy('id')->pluck('id')->map(fn ($id) => (string) $id)->all() ?: [ListTable::NULL]];

        return $recordFilter + ['base.' . HistoryList::CHANGED_AT => $this->base->recent()];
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
            Carbon::parse($recent['from'], $timezone)->startOfDay()->utc()->format('Y-m-d H:i:s'),
            Carbon::parse($recent['to'], $timezone)->endOfDay()->utc()->format('Y-m-d H:i:s'),
        ];
    }
}
