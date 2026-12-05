<?php

namespace App\Support\ListSettings\Definitions;

use App\Enums\AiBatchStatus;
use App\Enums\AiBatchTarget;
use App\Enums\AiBatchTrigger;
use App\Enums\AiMode;
use App\Models\AiBatch;
use App\Repositories\AiBatchRepository;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;

/**
 * AIまとめて実行履歴一覧（/ai/batches）の一覧（D-153）。
 *
 * 行：選択中のブログのまとめて実行。並べ替えていないときは、新しい順。ID から、まとめて実行の詳細（/ai/batches/{id}）を開く。
 * 最初の設定（⑦）：ID・実行モード・きっかけ・対象・モデル（計算した項目：推論の深さも）・状態・
 * 進み具合（計算した項目：記事ごとの結果から数える。④）・費用の目安（計算した項目）・日時
 */
final class AiBatchList extends ListDefinition
{
    /** @var array<int|string, array{counts: array<string, int>, cost: float}> */
    protected array $progress = [];

    public function key(): string
    {
        return 'ai-batches';
    }

    public function title(): string
    {
        return 'AIまとめて実行履歴一覧';
    }

    public function table(): string
    {
        return 'ai_batches';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.purpose', 'label' => '実行モード'],
            ['key' => 'base.trigger', 'label' => 'きっかけ'],
            ['key' => 'base.target', 'label' => '対象'],
            ['key' => 'computed.model', 'label' => 'モデル'],
            ['key' => 'base.status', 'label' => '状態'],
            ['key' => 'computed.progress', 'label' => '進み具合'],
            ['key' => 'computed.cost', 'label' => '費用の目安'],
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
            'base.purpose' => self::enumChoices(AiMode::class),
            'base.trigger' => self::enumChoices(AiBatchTrigger::class),
            'base.target'  => self::enumChoices(AiBatchTarget::class),
            'base.status'  => self::enumChoices(AiBatchStatus::class),
        ];
    }

    /**
     * 記事ごとの結果の数と費用の目安（AiBatchRepository::progress。行ごとに1回だけ数える）
     *
     * @return array{counts: array<string, int>, cost: float}
     */
    protected function progressOf(AiBatch $batch): array
    {
        return $this->progress[$batch->id] ??= app(AiBatchRepository::class)->progress($batch);
    }

    public function computed(): array
    {
        return [
            'model' => [
                'name' => 'モデルと推論の深さ',
                'type' => 'text',
                'sql'  => fn (string $alias) => "concat(coalesce({$alias}.model, ''), ' / ', coalesce({$alias}.reasoning_effort, ''))",
            ],
            // 進み具合：終わった記事の数（成功・失敗・飛ばした）/ 全ての記事（失敗の数）
            'progress' => [
                'name' => '進み具合',
                'type' => 'text',
                'load' => $this->perModel(AiBatch::class, function (AiBatch $batch) {
                    $counts = $this->progressOf($batch)['counts'];
                    $finished = array_sum(array_intersect_key($counts, array_flip(['succeeded', 'failed', 'skipped'])));

                    return "{$finished} / {$batch->total_count}（失敗 " . ($counts['failed'] ?? 0) . '）';
                }),
            ],
            'cost' => [
                'name' => '費用の目安',
                'type' => 'text',
                'load' => $this->perModel(AiBatch::class, fn (AiBatch $batch) => '$' . number_format($this->progressOf($batch)['cost'], 4)),
            ],
        ];
    }

    public function recordUrl(string $table, mixed $id): ?string
    {
        return $table === 'ai_batches' ? route('ai.batches.show', ['id' => $id]) : parent::recordUrl($table, $id);
    }

    public function emptyText(): string
    {
        return 'まだ実行していません。';
    }
}
