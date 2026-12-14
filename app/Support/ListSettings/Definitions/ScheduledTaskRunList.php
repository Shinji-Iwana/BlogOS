<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\ScheduledTaskRun;
use App\Services\Schedule\ScheduledTaskService;
use App\Support\ListSettings\ListDefinition;
use App\Support\ScheduledTasks;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\HtmlString;

/**
 * 定期実行履歴（/scheduled-tasks/runs）の一覧（D-153）。
 *
 * 行：全ての定期実行・即時実行の記録（ブログによらない）。並べ替えていないときは、開始の新しい順。
 * 最初の設定（⑦）：ID・内容（検索可。以前の「定期実行」の絞り込みの代わり。選ぶ欄はメニューと同じ順）・きっかけ（計算した項目：実行した人と、遅れて始めたこと）・
 * 状態（計算した項目：失敗・止まったものは赤、Queue の待ち）・開始・終了・かかった時間・ブログ・処理・変更・問題（1以上は赤）・メモリ・結果（計算した項目：エラー・メッセージ・出力の折りたたみ）
 * 定期実行の詳細の「履歴」パネル（ScheduledTaskDetailRunList）は、これを元にする（D-189-05）
 */
class ScheduledTaskRunList extends ListDefinition
{
    public function key(): string
    {
        return 'scheduled-task-runs';
    }

    public function title(): string
    {
        return '定期実行履歴一覧';
    }

    public function table(): string
    {
        return 'scheduled_task_runs';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.task_key', 'label' => '内容', 'search' => true],
            ['key' => 'computed.trigger', 'label' => 'きっかけ'],
            ['key' => 'computed.status', 'label' => '状態'],
            ['key' => 'base.started_at', 'label' => '開始'],
            ['key' => 'base.finished_at', 'label' => '終了'],
            ['key' => 'base.duration_seconds', 'label' => 'かかった時間'],
            ['key' => 'base.blog_count', 'label' => 'ブログ'],
            ['key' => 'base.processed_count', 'label' => '処理'],
            ['key' => 'base.changed_count', 'label' => '変更'],
            ['key' => 'base.error_count', 'label' => '問題'],
            ['key' => 'base.peak_memory_mb', 'label' => 'メモリ'],
            ['key' => 'computed.result', 'label' => '結果'],
        ];
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderByDesc("{$alias}.started_at")->orderByDesc("{$alias}.id");
    }

    /**
     * 内容は、メニューの「設定 → 定期実行」と同じ順と名前（メニューにない記録は、記録の名前）
     */
    public function choices(): array
    {
        $tasks = [];
        foreach (ScheduledTasks::MENU as $key) {
            $tasks[$key] = ScheduledTasks::menuLabel($key);
        }
        foreach (array_keys(ScheduledTasks::TASKS) as $key) {
            $tasks[$key] ??= ScheduledTasks::get($key)['label'] ?? $key;
        }

        return [
            'base.task_key' => $tasks,
            'base.trigger'  => ScheduledTaskRun::TRIGGERS,
        ];
    }

    public function formats(): array
    {
        return [
            'base.duration_seconds' => fn ($value) => ScheduledTaskService::duration($value !== null ? (int) $value : null),
            'base.error_count'      => fn ($value) => (int) $value > 0 ? new HtmlString('<span class="text-error">' . e((string) $value) . '</span>') : null,
            'base.peak_memory_mb'   => fn ($value) => $value !== null ? "{$value}MB" : null,
        ];
    }

    public function computed(): array
    {
        return [
            // きっかけ：定期実行・今すぐ実行（実行した人）。予定より2分以上遅れて始めたときは、その時間
            'trigger' => [
                'name' => 'きっかけ（実行した人・遅れ）',
                'type' => 'text',
                'load' => $this->perModel(ScheduledTaskRun::class, function (ScheduledTaskRun $run) {
                    $html = e((ScheduledTaskRun::TRIGGERS[$run->trigger] ?? $run->trigger) . ($run->requester ? "（{$run->requester->name}）" : ''));
                    if (($delay = $run->delaySeconds()) !== null && $delay >= 120) {
                        $html .= '<br><span class="text-warn">' . e('予定より ' . ScheduledTaskService::duration($delay) . '遅れて開始') . '</span>';
                    }

                    return new HtmlString($html);
                }, ['requester:id,name']),
            ],
            // 状態：失敗・止まったもの（実行中のまま長く経ったもの）は赤。Queue の処理を待っているときは、その数
            'status' => [
                'name' => '状態（Queue の待ち）',
                'type' => 'text',
                'load' => $this->perModel(ScheduledTaskRun::class, function (ScheduledTaskRun $run) {
                    $html = e($run->statusLabel());
                    if ($run->status === 'running' && $run->pending_jobs > 0 && ! $run->isStale()) {
                        $html .= '<br>' . e("（Queue の処理 {$run->pending_jobs}件を待っています）");
                    }

                    return new HtmlString($run->status === 'failed' || $run->isStale() ? '<span class="text-error">' . $html . '</span>' : $html);
                }),
            ],
            // 結果：エラー（赤）・メッセージ・出力（折りたたみ）
            'result' => [
                'name' => 'エラー・メッセージ・出力',
                'type' => 'long',
                'load' => $this->perModel(ScheduledTaskRun::class, fn (ScheduledTaskRun $run) => new HtmlString(
                    ($run->error ? '<span class="text-error" style="white-space:pre-wrap;">' . e($run->error) . '</span><br>' : '')
                    . e((string) $run->message)
                    . ($run->output ? '<details><summary>出力</summary><pre style="white-space:pre-wrap; margin:0;">' . e($run->output) . '</pre></details>' : ''))),
            ],
        ];
    }

    public function emptyText(): string
    {
        return '記録はまだありません。';
    }
}
