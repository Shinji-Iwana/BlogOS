<?php

namespace App\Support\ListSettings\Definitions;

use App\Enums\AiPriceChangeStatus;
use App\Models\AiPriceChange;
use App\Services\Ai\AiPriceCheckService;
use App\Support\DisplayTime;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;

/**
 * OpenAI API料金表との同期履歴（/ai/prices/history）の一覧（D-153）。
 *
 * 行：料金表の変更の記録（確認待ちのものは出さない。画面「AIの費用と残高」で確認する。D-189-03）。並べ替えていないときは、新しい順。
 * 最初の設定（⑦）：ID・日時（計算した項目：確認した日時、なければ記録した日時）・項目（計算した項目：料金表の項目の名前）・変更前・変更後・状態・確認した人（なければ「（自動）」）
 */
final class AiPriceChangeList extends ListDefinition
{
    public function key(): string
    {
        return 'ai-price-changes';
    }

    public function title(): string
    {
        return 'OpenAI API料金表との同期履歴一覧';
    }

    public function table(): string
    {
        return 'ai_price_changes';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'computed.date', 'label' => '日時'],
            ['key' => 'computed.item', 'label' => '項目'],
            ['key' => 'base.old_value', 'label' => '変更前'],
            ['key' => 'base.new_value', 'label' => '変更後'],
            ['key' => 'base.status', 'label' => '状態'],
            ['key' => 'decided_by.name', 'label' => '確認した人'],
        ];
    }

    public function scope(Builder $query, string $alias): void
    {
        $query->where("{$alias}.status", '!=', AiPriceChangeStatus::Pending->value);
    }

    public function choices(): array
    {
        return ['base.status' => self::enumChoices(AiPriceChangeStatus::class)];
    }

    public function formats(): array
    {
        return [
            'base.old_value'  => fn ($value) => $value ?? '-',
            'decided_by.name' => fn ($value) => $value ?? '（自動）',
        ];
    }

    public function computed(): array
    {
        return [
            'date' => [
                'name'   => '確認した日時（なければ記録した日時）',
                'type'   => 'datetime',
                'sql'    => fn (string $alias) => "coalesce({$alias}.decided_at, {$alias}.created_at)",
                'filter' => null,
                'format' => fn ($value) => $value !== null ? DisplayTime::format($value) : null,
            ],
            'item' => [
                'name' => '料金表の項目',
                'type' => 'text',
                'load' => $this->perModel(AiPriceChange::class, fn (AiPriceChange $change) => AiPriceCheckService::label($change->price_key, $change->field)),
            ],
        ];
    }
}
