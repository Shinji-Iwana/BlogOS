<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\AffiliateProgram;
use App\Support\ListSettings\ListDefinition;
use App\Support\ListSettings\ListTable;
use Illuminate\Database\Query\Builder;

/**
 * アフィリエイト提携先詳細（/materials/programs/{id}）の「教材」パネルの一覧（D-160-03）。
 *
 * 行：リンクのどれかがこのプログラムの教材（AffiliateProgramService::materialsOf）。リンクを読んで決める集まりのため、コントローラーが教材の ID を渡す（forProgram）。
 * 一覧パネルと同じ部品で、「検索条件」の表（アフィリエイト提携先：名前）・全○件・15行を超える分のスクロール・ページ送り・設定（歯車）・DB のアイコンを出す。
 * DB のアイコンは、BlogOS の DB の素材（materials）の一覧を、この教材の ID の集まりを条件にして開く（carriedFilters。ListTable::idSetFilter）。
 * 条件パネル・変更履歴パネルは出さない（詳細の画面の中のパネルのため）。ID から教材の編集を開く。
 * 最初の設定：ID・名前・種類・状態。並べ替えていないときは、ID の順（登録の順）。
 */
final class ProgramMaterialList extends ListDefinition
{
    /** 詳細を開いているプログラム（表示項目のポップアップの「更新」では使わない） */
    protected ?AffiliateProgram $program = null;

    /** @var list<int> 行にする教材の ID */
    protected array $ids = [];

    /**
     * @param  list<int>  $ids  リンクのどれかがこのプログラムの教材の ID
     */
    public function forProgram(AffiliateProgram $program, array $ids): static
    {
        $this->program = $program;
        $this->ids = array_values(array_map('intval', $ids));

        return $this;
    }

    public function key(): string
    {
        return 'program-materials';
    }

    public function title(): string
    {
        return 'アフィリエイト提携先詳細教材';
    }

    public function table(): string
    {
        return 'materials';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.id'],
            ['key' => 'base.name'],
            ['key' => 'base.kind'],
            ['key' => 'base.status'],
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
        $this->ids !== [] ? $query->whereIn("{$alias}.id", $this->ids) : $query->whereRaw('1 = 0');
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderBy("{$alias}.id");
    }

    public function carriedFilters(): array
    {
        return ['base.id' => $this->ids !== [] ? array_map('strval', $this->ids) : [ListTable::NULL]];
    }

    public function fixedConditions(): array
    {
        return $this->program !== null ? ['アフィリエイト提携先' => $this->program->name] : [];
    }

    /**
     * 教材は、教材の編集を開く（教材の詳細の画面はない）
     */
    public function recordUrl(string $table, mixed $id): ?string
    {
        return $table === 'materials' ? route('materials.edit', ['id' => $id]) : parent::recordUrl($table, $id);
    }

    public function prefix(): string
    {
        return 'materials_';
    }

    public function emptyText(): string
    {
        return 'このプログラムのリンクを持つ教材はありません。';
    }
}
