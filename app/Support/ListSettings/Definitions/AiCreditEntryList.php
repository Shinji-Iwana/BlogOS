<?php

namespace App\Support\ListSettings\Definitions;

use App\Enums\AiCreditEntryType;
use App\Models\AiCreditEntry;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;

/**
 * AIの費用と残高（OpenAI。/ai/credits）の「登録の記録」パネルの一覧（D-182-01。以前は partials/history-count と ListPage の表）。
 *
 * 行：OpenAI の画面で見た残高と、課金した額の登録（全ブログ共通）。並べ替えていないときは、日時の新しい順（見出し「日時」に ↓）。
 * 最初の設定：ID・日時・種類・金額・その時点の BlogOS の見込み・差（計算した項目）・メモ・登録した人。行ごとの「削除」は、表示項目の外の右端（ai/credits/partials/entry-actions）
 */
final class AiCreditEntryList extends ListDefinition
{
    public function key(): string
    {
        return 'ai-credit-entries';
    }

    public function title(): string
    {
        return 'AIの費用と残高（OpenAI）登録の記録';
    }

    public function table(): string
    {
        return 'ai_credit_entries';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.occurred_at', 'label' => '日時'],
            ['key' => 'base.type', 'label' => '種類'],
            ['key' => 'base.amount', 'label' => '金額'],
            ['key' => 'computed.estimate', 'label' => 'その時点の BlogOS の見込み・差'],
            ['key' => 'base.note', 'label' => 'メモ'],
            ['key' => 'created_by.name', 'label' => '登録した人'],
        ];
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderByDesc("{$alias}.occurred_at")->orderByDesc("{$alias}.id");
    }

    public function defaultSort(): ?array
    {
        return ['base.occurred_at', 'desc'];
    }

    public function choices(): array
    {
        return ['base.type' => self::enumChoices(AiCreditEntryType::class)];
    }

    public function formats(): array
    {
        return [
            'base.amount'     => fn ($value) => $value !== null ? '$' . number_format((float) $value, 2) : null,
            'created_by.name' => fn ($value) => $value ?? '-',
        ];
    }

    public function computed(): array
    {
        return [
            // 残高の登録：その時点の BlogOS の見込みと、登録した額との差（以前の表と同じ形。課金の登録は空）
            'estimate' => [
                'name' => 'その時点の BlogOS の見込み・差',
                'type' => 'text',
                'load' => $this->perModel(AiCreditEntry::class, fn (AiCreditEntry $entry) => $entry->estimated_balance !== null
                    ? '$' . number_format((float) $entry->estimated_balance, 2) . '（差 ' . sprintf('%+.2f', $entry->amount - $entry->estimated_balance) . '）'
                    : null),
            ],
        ];
    }

    public function emptyText(): string
    {
        return 'まだ登録はありません。';
    }
}
