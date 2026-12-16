<?php

namespace App\Support\ListSettings\Definitions;

use App\Enums\Judgment;
use App\Models\ArticleDraft;
use App\Models\RevisionFinding;
use App\Services\Quality\QualityStandard;
use App\Support\ListSettings\ListDefinition;
use App\Support\ListSettings\ListTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * 編集案の画面（/drafts/{id}/edit）の「指摘と対応」パネルの一覧（D-194-05。以前は決まった列の表と、表示件数の行）。
 *
 * 行：この編集案の、最新の記事改修（AI の実行）に渡した指摘（D-47）。並べ替えていないときは、番号の順（見出しに ↑）。
 * 未解消の行は赤（row-danger）、一部解消の行は黄（row-attention）。条件パネル・履歴パネルは出さない（編集案の画面の中のパネルのため）。
 * 最初の設定（⑦）：ID・番号・項目（改修前の判定も）・指摘（どこが・何が足りないか・どう直すか）・改修での対応（説明も）・改修後（説明も）。以前の表と同じ中身
 */
final class DraftRevisionFindingList extends ListDefinition
{
    /** 開いている編集案（表示項目のポップアップの「更新」では使わない） */
    protected ?ArticleDraft $draft = null;

    /** ブログの品質基準（項目の名前に使う） */
    protected ?QualityStandard $standard = null;

    public function forDraft(ArticleDraft $draft, QualityStandard $standard): static
    {
        $this->draft = $draft;
        $this->standard = $standard;

        return $this;
    }

    public function key(): string
    {
        return 'draft-revision-findings';
    }

    /**
     * 表示項目のポップアップの題名は「画面名＋パネル名＋表示項目」（編集案詳細指摘と対応表示項目）
     */
    public function title(): string
    {
        return '編集案詳細指摘と対応';
    }

    public function table(): string
    {
        return 'revision_findings';
    }

    public function prefix(): string
    {
        return 'rf_';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.number', 'label' => '番号'],
            ['key' => 'base.item_key', 'label' => '項目（改修前）'],
            ['key' => 'computed.finding', 'label' => '指摘'],
            ['key' => 'base.response_status', 'label' => '改修での対応'],
            ['key' => 'base.check_status', 'label' => '改修後'],
        ];
    }

    public function filterable(): bool
    {
        return false;
    }

    public function history(): ?array
    {
        return null;
    }

    /**
     * この編集案の最新の記事改修（AI の実行）の ID（なければ null）
     */
    public function generationId(): ?int
    {
        if ($this->draft === null) {
            return null;
        }
        $id = RevisionFinding::where('article_draft_id', $this->draft->id)->max('ai_generation_id');

        return $id !== null ? (int) $id : null;
    }

    public function scope(Builder $query, string $alias): void
    {
        $this->scopeSelectedBlog($query, $alias);
        $query->where("{$alias}.ai_generation_id", $this->generationId() ?? 0);
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderBy("{$alias}.number")->orderBy("{$alias}.id");
    }

    public function defaultSort(): ?array
    {
        return ['base.number', 'asc'];
    }

    public function choices(): array
    {
        return [
            'base.judgment'        => self::enumChoices(Judgment::class),
            'base.response_status' => RevisionFinding::RESPONSES,
            'base.check_status'    => RevisionFinding::CHECKS,
        ];
    }

    public function computed(): array
    {
        return [
            // 指摘：どこが・何が足りないか・どう直すか
            'finding' => [
                'name' => '指摘（どこが・何が足りないか・どう直すか）',
                'type' => 'long',
                'load' => $this->perModel(RevisionFinding::class, function (RevisionFinding $finding) {
                    $parts = [];
                    foreach (['location' => 'どこが', 'problem' => '何が足りないか', 'fix' => 'どう直すか'] as $column => $label) {
                        if ($finding->{$column}) {
                            $parts[] = '<strong>' . e($label) . '：</strong>' . e($finding->{$column});
                        }
                    }

                    return $parts !== [] ? new HtmlString(implode('<br>', $parts)) : null;
                }),
            ],
        ];
    }

    public function formats(): array
    {
        return [
            // 項目：品質基準の項目の名前と、改修前の判定
            'base.item_key' => function ($value, $row) {
                $finding = $this->finding($row);
                $items = $this->standard?->allItems() ?? [];
                $label = $items[$value]['label'] ?? $this->standard?->required[$value]['label'] ?? $value;

                return $finding ? $label . '（' . $finding->judgment->label() . '）' : $label;
            },
            // 改修での対応：回答と、どこをどう直したか（直さなかった理由）
            'base.response_status' => fn ($value, $row) => $this->withNote(RevisionFinding::RESPONSES[$value] ?? '（回答なし）', $this->finding($row)?->response_note),
            // 改修後：確認の結果と、その説明
            'base.check_status' => fn ($value, $row) => $this->withNote(RevisionFinding::CHECKS[$value] ?? '未確認', $this->finding($row)?->check_note),
        ];
    }

    /**
     * 未解消の行は赤、一部解消の行は黄（以前の表と同じ）。セルの形のために、行の指摘をまとめて読んでおく
     */
    public function rowClasses(array $ids): array
    {
        $this->findings = $this->models(RevisionFinding::class, $ids);

        return $this->findings
            ->filter(fn (RevisionFinding $finding) => in_array($finding->check_status, ['unresolved', 'partial'], true))
            ->map(fn (RevisionFinding $finding) => $finding->check_status === 'unresolved' ? 'row-danger' : 'row-attention')->all();
    }

    /**
     * 「検索条件」の表：編集案：#ID
     */
    public function fixedConditions(): array
    {
        return $this->draft !== null ? ['編集案' => '#' . $this->draft->id] : [];
    }

    /**
     * DB のアイコン：表の行の ID の集まり（開く先で、行を選ぶ条件にする）
     */
    public function carriedFilters(): array
    {
        if ($this->draft === null) {
            return [];
        }
        $ids = DB::table($this->table())->where('ai_generation_id', $this->generationId() ?? 0)->orderBy('id')->pluck('id')->map(fn ($id) => (string) $id)->all();

        return ['base.id' => $ids !== [] ? $ids : [ListTable::NULL]];
    }

    public function emptyText(): string
    {
        return 'ありません。';
    }

    /** @var \Illuminate\Support\Collection<int, RevisionFinding>|null 表に出す行の指摘（rowClasses で、ページの行の分をまとめて読む） */
    protected ?\Illuminate\Support\Collection $findings = null;

    protected function finding(object $row): ?RevisionFinding
    {
        $id = $row->__id ?? null;

        return $id === null ? null : ($this->findings?->get($id) ?? RevisionFinding::find($id));
    }

    protected function withNote(string $label, ?string $note): HtmlString|string
    {
        return $note ? new HtmlString(e($label) . '<br><span class="text-muted">' . e($note) . '</span>') : $label;
    }
}
