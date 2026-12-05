<?php

namespace App\Support\ListSettings\Definitions;

use App\Enums\AiExecutionMethod;
use App\Enums\AiGenerationStatus;
use App\Enums\AiMode;
use App\Models\AiGeneration;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;

/**
 * AI実行履歴一覧（/ai）の一覧（D-153）。
 *
 * 行：選択中のブログの AI の実行。並べ替えていないときは、新しい順。ID から、AI実行の記録（/ai/{id}）を開く。
 * 最初の設定（⑦）：ID・実行モード（計算した項目：改修の範囲も）・対象（計算した項目：編集案・記事の名前）・状態・実行方式・モデル・日時
 */
final class AiGenerationList extends ListDefinition
{
    public function key(): string
    {
        return 'ai-generations';
    }

    public function title(): string
    {
        return 'AI実行履歴一覧';
    }

    public function table(): string
    {
        return 'ai_generations';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'computed.mode', 'label' => '実行モード'],
            ['key' => 'computed.target', 'label' => '対象'],
            ['key' => 'base.status', 'label' => '状態'],
            ['key' => 'base.execution_method', 'label' => '実行方式'],
            ['key' => 'base.model', 'label' => 'モデル'],
            ['key' => 'base.created_at', 'label' => '日時'],
        ];
    }

    public function scope(Builder $query, string $alias): void
    {
        $this->scopeSelectedBlog($query, $alias);
    }

    public function choices(): array
    {
        return [
            'base.purpose'          => self::enumChoices(AiMode::class),
            'base.status'           => self::enumChoices(AiGenerationStatus::class),
            'base.execution_method' => self::enumChoices(AiExecutionMethod::class),
        ];
    }

    public function computed(): array
    {
        return [
            // 実行モード（記事改修は、改修の範囲も）
            'mode' => [
                'name' => '実行モード（改修の範囲）',
                'type' => 'text',
                'load' => $this->perModel(AiGeneration::class, fn (AiGeneration $generation) => $generation->purpose->label() . ($generation->revision_scope ? '（' . $generation->revision_scope->label() . '）' : '')),
            ],
            // 対象：編集案（#ID）・記事の名前。どれでもなければ「（新規）」
            'target' => [
                'name' => '対象（編集案・記事）',
                'type' => 'text',
                'load' => $this->perModel(AiGeneration::class, fn (AiGeneration $generation) => $generation->draft ? '編集案 #' . $generation->draft->id : (($generation->post ?? $generation->page)?->title_raw ?? '（新規）'), ['post:id,title_raw', 'page:id,title_raw', 'draft:id']),
            ],
        ];
    }

    public function recordUrl(string $table, mixed $id): ?string
    {
        return $table === 'ai_generations' ? route('ai.generations.show', ['id' => $id]) : parent::recordUrl($table, $id);
    }
}
