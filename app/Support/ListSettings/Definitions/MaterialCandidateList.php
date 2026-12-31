<?php

namespace App\Support\ListSettings\Definitions;

use App\Enums\MaterialKind;
use App\Enums\MaterialSuggestionType;
use App\Enums\SuggestionStatus;
use App\Models\MaterialSuggestion;
use App\Support\DisplayTime;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;

/**
 * 教材案一覧（/materials/suggestions）の「新しい教材の候補」パネルの一覧（D-197-01。以前は決まった列の表と、表示件数の行）。
 *
 * 行：選択中のブログの、確認待ちの新しい教材の候補（material_suggestions の type=candidate・status=pending）。
 * 並べ替えていないときは、作った順（ID の昇順。見出しに ↑）。ID から候補の確認の画面（/materials/suggestions/{id}）を開く（以前の「確認する」のリンク）。
 * 条件パネル・履歴パネルは出さない（教材案一覧の中のパネルのため）。
 * 最初の設定（⑦）：ID・名前・種類・版・出版日・新しい版の元の教材・AIの理由・作成日時。以前の表と同じ中身
 */
final class MaterialCandidateList extends ListDefinition
{
    public function key(): string
    {
        return 'material-candidates';
    }

    /**
     * 表示項目のポップアップの題名は「画面名＋パネル名＋表示項目」（教材案一覧新しい教材の候補表示項目）
     */
    public function title(): string
    {
        return '教材案一覧新しい教材の候補';
    }

    public function table(): string
    {
        return 'material_suggestions';
    }

    public function prefix(): string
    {
        return 'mc_';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.name', 'label' => '名前'],
            ['key' => 'base.kind', 'label' => '種類'],
            ['key' => 'computed.edition', 'label' => '版・出版日'],
            ['key' => 'related_material_id.name', 'label' => '新しい版の元の教材'],
            ['key' => 'base.reason', 'label' => 'AIの理由'],
            ['key' => 'base.created_at', 'label' => '作成日時'],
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

    public function scope(Builder $query, string $alias): void
    {
        $this->scopeSelectedBlog($query, $alias);
        $query->where("{$alias}.type", MaterialSuggestionType::Candidate->value)
            ->where("{$alias}.status", SuggestionStatus::Pending->value);
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderBy("{$alias}.id");
    }

    public function defaultSort(): ?array
    {
        return ['base.id', 'asc'];
    }

    public function choices(): array
    {
        return [
            'base.kind'   => self::enumChoices(MaterialKind::class),
            'base.type'   => self::enumChoices(MaterialSuggestionType::class),
            'base.status' => self::enumChoices(SuggestionStatus::class),
        ];
    }

    public function computed(): array
    {
        return [
            // 版・出版日：AI が調べた値（data の edition・published_on）。以前の表と同じ。日付は yyyy/MM/dd（D-221-01）
            'edition' => [
                'name' => '版・出版日',
                'type' => 'string',
                'load' => $this->perModel(MaterialSuggestion::class, fn (MaterialSuggestion $suggestion) => trim(($suggestion->data['edition'] ?? '') . ' ' . DisplayTime::dates($suggestion->data['published_on'] ?? '')) ?: null),
            ],
        ];
    }

    public function sourceLabels(): array
    {
        return [
            'related_material_id' => '新しい版の元の教材',
        ];
    }

    /**
     * 候補は候補の確認の画面、新しい版の元の教材は教材の編集の画面を開く。ほかのテーブルは、DB確認の画面の詳細
     */
    public function recordUrl(string $table, mixed $id): ?string
    {
        return match ($table) {
            'material_suggestions' => route('materials.suggestions.show', ['id' => $id]),
            'materials'            => route('materials.edit', ['id' => $id]),
            default                => parent::recordUrl($table, $id),
        };
    }

    /**
     * DB のアイコンから開く DB確認の一覧（教材の案）は、確認待ちの新しい教材の候補だけ
     */
    public function carriedFilters(): array
    {
        return ['base.type' => [MaterialSuggestionType::Candidate->value], 'base.status' => [SuggestionStatus::Pending->value]];
    }

    public function emptyText(): string
    {
        return 'ありません。';
    }
}
