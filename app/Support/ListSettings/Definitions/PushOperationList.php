<?php

namespace App\Support\ListSettings\Definitions;

use App\Enums\PushOperationType;
use App\Enums\PushResourceType;
use App\Enums\PushState;
use App\Models\WordPressPushOperation;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;

/**
 * WordPress反映履歴一覧（/push-operations）の一覧（D-153）。
 *
 * 行：選択中のブログの WordPress への反映の記録。並べ替えていないときは、新しい順（ID の降順。見出しに ↓）。ID から、反映の記録の画面を開く。
 * 結果が確定していない記録（送信済み・不明・WordPress 成功）の行は赤（以前の画面と同じ）。
 * 最初の設定（⑦）：ID・対象（計算した項目：種類と名前）・操作・状態（検索可）・承認・日時・メッセージ
 * 投稿詳細・固定ページ詳細の「反映記録」パネル（ArticlePushOperationList）は、これを元にする（D-189-02）
 */
class PushOperationList extends ListDefinition
{
    public function key(): string
    {
        return 'push-operations';
    }

    public function title(): string
    {
        return 'WordPress反映履歴一覧';
    }

    public function table(): string
    {
        return 'wordpress_push_operations';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'computed.target', 'label' => '対象'],
            ['key' => 'base.operation', 'label' => '操作'],
            ['key' => 'base.state', 'label' => '状態', 'search' => true],
            ['key' => 'approved_by.name', 'label' => '承認'],
            ['key' => 'base.created_at', 'label' => '日時'],
            ['key' => 'base.message', 'label' => 'メッセージ'],
        ];
    }

    public function scope(Builder $query, string $alias): void
    {
        $this->scopeSelectedBlog($query, $alias);
    }

    public function defaultSort(): ?array
    {
        return ['base.id', 'desc'];
    }

    public function choices(): array
    {
        return [
            'base.resource_type' => self::enumChoices(PushResourceType::class),
            'base.operation'     => self::enumChoices(PushOperationType::class),
            'base.state'         => self::enumChoices(PushState::class),
        ];
    }

    public function computed(): array
    {
        return [
            // 対象：種類と名前（例：投稿：タイトル）
            'target' => [
                'name' => '対象（種類と名前）',
                'type' => 'text',
                'load' => $this->perModel(WordPressPushOperation::class, fn (WordPressPushOperation $operation) => $operation->resource_type->label() . '：' . $operation->targetLabel(),
                    ['draft:id,title_raw', 'post:id,title_raw', 'page:id,title_raw', 'category:id,name', 'tag:id,name', 'media:id,title_raw']),
            ],
        ];
    }

    /**
     * 結果が確定していない記録の行は赤（WORDPRESS_API 24-1）
     */
    public function rowClasses(array $ids): array
    {
        $locking = array_map(fn (PushState $state) => $state->value, PushState::locking());

        return $this->models(WordPressPushOperation::class, $ids)
            ->filter(fn (WordPressPushOperation $operation) => in_array($operation->state->value, $locking, true))
            ->map(fn () => 'row-error')->all();
    }

    public function recordUrl(string $table, mixed $id): ?string
    {
        return $table === 'wordpress_push_operations' ? route('push-operations.show', ['id' => $id]) : parent::recordUrl($table, $id);
    }

    public function emptyText(): string
    {
        return 'ありません。';
    }
}
