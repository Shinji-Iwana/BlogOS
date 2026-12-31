<?php

namespace App\Services\Dashboard;

use App\Enums\SyncStatus;
use App\Models\ScheduledTaskRun;
use App\Models\SyncRun;
use App\Services\Sync\SyncService;
use App\Support\DisplayTime;
use App\Support\ScheduledTasks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * トップページの定期実行のパネルの行（ironman テーマ。D-211-01）。
 *
 * AI の稼働状況の「同期」が数える裏の処理（AiCrewService::otherJobs）の詳しい版。処理は定期実行の13件の種類ごとにまとめる
 * （裏の処理は、どれも13件のどれかの処理。画面から動かした同期なども、同じ種類にまとめる）。
 * ・実行中・待機中：裏の処理の待ち行列（AI 以外）の処理中・開始待ちと、実行中の同期の記録（AI の稼働状況の同期と同じ判定）
 * ・それ以外：最後の結果（定期実行・即時実行の記録。WordPress との同期は、画面から動かした同期の記録の新しい方）
 * ・並び：実行中 → 待機中 → 失敗 → 要対応 → それ以外（新しい順）。パネルには上から3つを出す
 * ・失敗・要対応は、後で同じ処理が成功すれば（要対応は、確認の結果が直れば）成功に戻る（最後の結果だけを見るため）
 */
class ScheduleRowsService
{
    /**
     * パネルに出す行の数
     */
    public const SHOWN = 3;

    /**
     * 裏の処理（Job のクラス）と、定期実行の種類。定期実行の即時実行（RunScheduledTaskJob）は、Job の中の種類を読む
     */
    public const JOB_TASKS = [
        'App\\Jobs\\SyncBlogJob'           => 'blogs:sync',
        'App\\Jobs\\GoogleFetchJob'        => 'google:fetch',
        'App\\Jobs\\InspectGoogleIndexJob' => 'google:inspect-index',
        'App\\Jobs\\MeasurePageSpeedJob'   => 'pagespeed:measure',
    ];

    /**
     * 並びの順（小さいほど上）
     */
    protected const RANK = ['running' => 0, 'waiting' => 1, 'failed' => 2, 'attention' => 3, 'done' => 4, 'none' => 5];

    /**
     * @param array $data DashboardDataService::notices の結果（syncStatus・wordpressNotice・scheduleNotice）
     * @return array{rows: array<int, array>, shown: array<int, array>, total: int, error: int, warn: int, stopped: bool, state: string}
     */
    public function build(array $data): array
    {
        $live = $this->liveTasks();
        $lastRuns = $this->lastRuns();
        $syncRun = $this->lastSyncRun($data['syncStatus'] ?? null);

        $rows = [];
        foreach (ScheduledTasks::TASKS as $key => $task) {
            $rows[] = $this->row($key, $task['label'], $live[$key] ?? null, $lastRuns[$key] ?? null, $key === 'blogs:sync' ? $syncRun : null, $data);
        }

        usort($rows, fn (array $a, array $b) => (self::RANK[$a['kind']] <=> self::RANK[$b['kind']]) ?: ($b['sort'] <=> $a['sort']));

        $stopped = (bool) ($data['scheduleNotice']['stopped'] ?? false);
        $error = count(array_filter($rows, fn (array $row) => $row['state'] === 'error')) + ($stopped ? 1 : 0);
        $warn = count(array_filter($rows, fn (array $row) => $row['state'] === 'warn'));

        return [
            'rows'    => $rows,
            'shown'   => array_slice($rows, 0, self::SHOWN),
            'total'   => count($rows),
            'error'   => $error,
            'warn'    => $warn,
            'stopped' => $stopped,
            'state'   => $error > 0 ? 'error' : ($warn > 0 ? 'warn' : 'ok'),
        ];
    }

    /**
     * 1つの種類の行
     *
     * @param array{run: string, at: int}|null $live
     */
    protected function row(string $key, string $label, ?array $live, ?ScheduledTaskRun $last, ?SyncRun $syncRun, array $data): array
    {
        $base = ['key' => $key, 'label' => $label];

        // 最後の結果（定期実行・即時実行の記録と、同期の記録の新しい方）
        $finishedAt = $last?->finished_at ?? ($last?->isStale() ? $last->started_at : null);
        $result = $last === null ? null : ($last->status === 'succeeded' ? 'ok' : 'failed');
        $trigger = $last ? (ScheduledTaskRun::TRIGGERS[$last->trigger] ?? $last->trigger) : null;
        $resultLabel = $result === 'failed' ? '失敗' : '成功';
        if ($syncRun !== null && ($finishedAt === null || $syncRun->finished_at->gt($finishedAt))) {
            $finishedAt = $syncRun->finished_at;
            $result = $syncRun->status === SyncStatus::Succeeded ? 'ok' : 'failed';
            $trigger = $syncRun->trigger->label();
            $resultLabel = $syncRun->status->label();
        }

        if ($live !== null) {
            $time = DisplayTime::format(Carbon::createFromTimestamp($live['at']), 'm/d H:i');

            return $base + [
                'kind'  => $live['run'],
                'value' => $live['run'] === 'running' ? '実行中' : '待機中',
                // 行の点の色は動いている状態。全体の数（正常・注意・要対応）は、最後の結果で数える
                'state' => $this->resultState($key, $result, $data),
                'note'  => ($live['run'] === 'running' ? '開始：' : '登録：') . $time,
                'sort'  => $live['at'],
            ];
        }

        if ($result === null) {
            // 記録がなくても、WordPress の更新の確認の結果（画面からの確認など）があれば出す
            $notice = $key === 'wordpress:check-updates' ? ($data['wordpressNotice'] ?? ['closed' => 0, 'updates' => 0]) : ['closed' => 0, 'updates' => 0];
            if ($notice['closed'] > 0) {
                return $base + ['kind' => 'attention', 'value' => '要対応', 'state' => 'error', 'note' => "公開停止のプラグイン {$notice['closed']}件", 'sort' => 0];
            }
            if ($notice['updates'] > 0) {
                return $base + ['kind' => 'done', 'value' => "更新 {$notice['updates']}件", 'state' => 'warn', 'note' => "更新 {$notice['updates']}件", 'sort' => 0];
            }

            return $base + ['kind' => 'none', 'value' => '未実行', 'state' => 'ok', 'note' => 'まだ実行していません', 'sort' => 0];
        }

        $notes = ['最後：' . DisplayTime::format($finishedAt, 'm/d H:i') . ($trigger ? "（{$trigger}）" : '')];
        $state = $this->resultState($key, $result, $data);
        $value = $resultLabel;
        $kind = $result === 'failed' ? 'failed' : 'done';

        // WordPress との同期：未解決の問題
        if ($key === 'blogs:sync' && ($issues = (int) ($data['syncStatus']['unresolved_issue_count'] ?? 0)) > 0) {
            $notes[] = "未解決の問題 {$issues}件";
        }
        // WordPress の更新の確認：公開停止のプラグインは要対応（失敗と同じく必ず出す）、更新は注意
        if ($key === 'wordpress:check-updates' && $result === 'ok') {
            $notice = $data['wordpressNotice'] ?? ['closed' => 0, 'updates' => 0];
            if ($notice['closed'] > 0) {
                [$value, $kind] = ['要対応', 'attention'];
                $notes[] = "公開停止のプラグイン {$notice['closed']}件";
            } elseif ($notice['updates'] > 0) {
                $value = "更新 {$notice['updates']}件";
            }
        }

        return $base + ['kind' => $kind, 'value' => $value, 'state' => $state, 'note' => implode(' / ', $notes), 'sort' => $finishedAt->getTimestamp()];
    }

    /**
     * 最後の結果の判定（全体の数と、パネルの色に使う）
     */
    protected function resultState(string $key, ?string $result, array $data): string
    {
        if ($result === 'failed') {
            return 'error';
        }
        if ($key === 'wordpress:check-updates') {
            $notice = $data['wordpressNotice'] ?? ['closed' => 0, 'updates' => 0];

            return $notice['closed'] > 0 ? 'error' : ($notice['updates'] > 0 ? 'warn' : 'ok');
        }
        if ($key === 'blogs:sync' && (int) ($data['syncStatus']['unresolved_issue_count'] ?? 0) > 0) {
            return 'warn';
        }

        return 'ok';
    }

    /**
     * 動いている・待っている処理（種類ごと。実行中が1つでもあれば実行中）
     *
     * @return array<string, array{run: string, at: int}>
     */
    protected function liveTasks(): array
    {
        $live = [];
        $mark = function (string $key, string $run, int $at) use (&$live) {
            if (! isset($live[$key]) || ($run === 'running' && $live[$key]['run'] !== 'running')) {
                $live[$key] = ['run' => $run, 'at' => $at];
            }
        };

        // 実行中の同期の記録（同期のロックの時間を過ぎたものは数えない。D-210-01）
        $sync = SyncRun::where('status', SyncStatus::Running)
            ->where('started_at', '>=', now()->subSeconds(SyncService::LOCK_SECONDS))
            ->orderByDesc('started_at')->first();
        if ($sync !== null) {
            $mark('blogs:sync', 'running', $sync->started_at->getTimestamp());
        }

        if (config('queue.default') !== 'database') {
            return $live;
        }

        $jobs = DB::table(config('queue.connections.database.table', 'jobs'))
            ->where('queue', '!=', (string) config('blogos.ai.queue'))
            ->where(fn ($query) => $query->whereNotNull('reserved_at')->orWhere('available_at', '<=', now()->getTimestamp()))
            ->get(['payload', 'reserved_at', 'created_at']);
        foreach ($jobs as $job) {
            $key = $this->taskOfJob((string) $job->payload);
            if ($key !== null && ScheduledTasks::get($key) !== null) {
                $mark($key, $job->reserved_at !== null ? 'running' : 'waiting', (int) ($job->reserved_at ?? $job->created_at));
            }
        }

        return $live;
    }

    /**
     * 待ち行列の処理の中身（payload）から、定期実行の種類を読む
     */
    public function taskOfJob(string $payload): ?string
    {
        $data = json_decode($payload, true);
        $class = is_array($data) ? (string) ($data['displayName'] ?? '') : '';
        if ($class === 'App\\Jobs\\RunScheduledTaskJob') {
            return preg_match('/taskKey";s:\d+:"([^"]+)"/', (string) ($data['data']['command'] ?? ''), $m) ? $m[1] : null;
        }

        return self::JOB_TASKS[$class] ?? null;
    }

    /**
     * 種類ごとの、最後の定期実行・即時実行の記録（終わったもの。実行中のまま止まったとみなすものは失敗として扱う）
     *
     * @return array<string, ScheduledTaskRun>
     */
    protected function lastRuns(): array
    {
        $runs = [];
        foreach (array_keys(ScheduledTasks::TASKS) as $key) {
            $run = ScheduledTaskRun::where('task_key', $key)
                ->where(fn ($query) => $query->whereNotNull('finished_at')
                    ->orWhere('started_at', '<', now()->subHours(ScheduledTaskRun::STALE_HOURS)))
                ->orderByDesc('started_at')->first();
            if ($run !== null) {
                $runs[$key] = $run;
            }
        }

        return $runs;
    }

    /**
     * 選択中のブログの、最後に終わった同期の記録（画面から動かした同期も含む）
     */
    protected function lastSyncRun(?array $syncStatus): ?SyncRun
    {
        $runId = $syncStatus['latest_run']['id'] ?? null;
        if ($runId === null) {
            return null;
        }
        $blogId = SyncRun::whereKey($runId)->value('blog_id');

        return SyncRun::where('blog_id', $blogId)->whereNotNull('finished_at')->orderByDesc('started_at')->first();
    }
}
