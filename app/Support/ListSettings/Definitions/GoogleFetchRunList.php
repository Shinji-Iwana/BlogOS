<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\GoogleFetchRun;
use App\Support\DisplayTime;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\HtmlString;

/**
 * Googleとの同期履歴（/google/fetch-runs）の一覧（D-153）。
 *
 * 行：選択中のブログの取得の記録。並べ替えていないときは、新しい順。
 * 最初の設定（⑦）：ID・日時・サービス・契機・結果・期間（計算した項目）・行数・メッセージ（計算した項目。応答本文の折りたたみも）
 */
final class GoogleFetchRunList extends ListDefinition
{
    public function key(): string
    {
        return 'google-fetch-runs';
    }

    public function title(): string
    {
        return 'Googleとの同期履歴一覧';
    }

    public function table(): string
    {
        return 'google_fetch_runs';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.started_at', 'label' => '日時'],
            ['key' => 'base.service', 'label' => 'サービス'],
            ['key' => 'base.trigger', 'label' => '契機'],
            ['key' => 'base.status', 'label' => '結果'],
            ['key' => 'computed.period', 'label' => '期間'],
            ['key' => 'base.row_count', 'label' => '行数'],
            ['key' => 'computed.message', 'label' => 'メッセージ'],
        ];
    }

    public function scope(Builder $query, string $alias): void
    {
        $this->scopeSelectedBlog($query, $alias);
    }

    public function computed(): array
    {
        return [
            'period' => [
                'name' => '期間',
                'type' => 'text',
                'sql'  => fn (string $alias) => "concat(coalesce({$alias}.date_from, ''), '〜', coalesce({$alias}.date_to, ''))",
                // 日付は yyyy/MM/dd（D-221-01）
                'format' => fn ($value) => is_string($value) ? DisplayTime::dates($value) : null,
            ],
            // メッセージと、失敗したときの応答本文（折りたたみ）
            'message' => [
                'name' => 'メッセージと応答本文',
                'type' => 'long',
                'load' => $this->perModel(GoogleFetchRun::class, fn (GoogleFetchRun $run) => new HtmlString(e((string) $run->message)
                    . ($run->error_body ? '<details><summary>' . e("応答本文（HTTP {$run->error_status}）") . '</summary><pre style="white-space:pre-wrap; word-break:break-all; max-height:200px; overflow:auto;">' . e($run->error_body) . '</pre></details>' : ''))),
            ],
        ];
    }
}
