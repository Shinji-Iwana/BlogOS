<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\SyncRun;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\HtmlString;

/**
 * WordPressとの同期履歴（/wordpress/sync-runs）の一覧（D-153）。
 *
 * 行：選択中のブログの同期の記録。並べ替えていないときは、開始の新しい順。
 * 最初の設定（⑦）：ID・きっかけ・結果・開始・終了・メッセージ・対象ごとの結果（計算した項目。以前の行を開くと出た表を、折りたたみで出す）
 */
final class SyncRunList extends ListDefinition
{
    public function key(): string
    {
        return 'wordpress-sync-runs';
    }

    public function title(): string
    {
        return 'WordPressとの同期履歴一覧';
    }

    public function table(): string
    {
        return 'sync_runs';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.trigger', 'label' => 'きっかけ'],
            ['key' => 'base.status', 'label' => '結果'],
            ['key' => 'base.started_at', 'label' => '開始'],
            ['key' => 'base.finished_at', 'label' => '終了'],
            ['key' => 'base.message', 'label' => 'メッセージ'],
            ['key' => 'computed.resources', 'label' => '対象ごとの結果'],
        ];
    }

    public function scope(Builder $query, string $alias): void
    {
        $this->scopeSelectedBlog($query, $alias);
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderByDesc("{$alias}.started_at")->orderByDesc("{$alias}.id");
    }

    public function computed(): array
    {
        return [
            // 対象（投稿・カテゴリなど）ごとの結果：取得・新規・変更・変更なし・削除・エラーの数とメッセージ（折りたたみ）
            'resources' => [
                'name' => '対象ごとの結果',
                'type' => 'long',
                'load' => $this->perModel(SyncRun::class, function (SyncRun $run) {
                    if ($run->resources->isEmpty()) {
                        return null;
                    }
                    $rows = $run->resources->map(fn ($resource) => '<tr><td>' . e($resource->resource_type) . '</td><td>' . e($resource->status->label()) . '</td>'
                        . collect([$resource->fetched_count, $resource->created_count, $resource->updated_count, $resource->unchanged_count, $resource->deleted_count, $resource->error_count])
                            ->map(fn ($count) => '<td class="cell-num">' . e((string) $count) . '</td>')->implode('')
                        . '<td>' . e((string) $resource->message) . '</td></tr>')->implode('');

                    return new HtmlString('<details class="sync-run"><summary>' . e($run->resources->count() . '件') . '</summary><div style="overflow-x:auto;"><table class="data">'
                        . '<thead><tr><th>対象</th><th>結果</th><th>取得</th><th>新規</th><th>変更</th><th>変更なし</th><th>削除</th><th>エラー</th><th>メッセージ</th></tr></thead>'
                        . '<tbody>' . $rows . '</tbody></table></div></details>');
                }, ['resources']),
            ],
        ];
    }

    public function emptyText(): string
    {
        return '記録はありません。';
    }
}
