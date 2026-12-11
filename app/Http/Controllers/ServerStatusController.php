<?php

namespace App\Http\Controllers;

use App\Models\EnvironmentCheck;
use App\Services\ServerStatusService;
use App\Support\SortableList;

/**
 * XServer情報（メニューの「情報 → XServer情報」。D-71）。読み取るだけで、DB への書き込み・削除はしない。
 * 全ブログ共通のため、ブログを選んでいなくても開ける。
 */
class ServerStatusController extends Controller
{
    public function index(ServerStatusService $status)
    {
        $database = $status->database();
        // サーバー環境の点検（D-88）で比べる、Web 側の PHP の版を記録する
        \App\Services\EnvironmentCheckService::rememberWebPhp();

        $environment = EnvironmentCheck::orderByRaw("field(target, '" . implode("','", EnvironmentCheck::TARGETS) . "')")->get();
        $backups = \App\Models\Backup::latest('started_at')->latest('id')->get();
        $prunable = collect($status->prunable())->values();
        $files = collect($status->files())->values();

        return view('server.index', [
            // サーバー環境の点検の最新の結果（D-88。定期実行 environment:check）
            'environment'    => $environment,
            // パネルの表（共通の一覧パネルと同じ見た目。見出しで並べ替え。D-177-01）。
            // 決まった並び（対象・記録・フォルダの順）の表は、その見出しに ↑（↑ ↓ はこの並び）。バックアップは作った日時の新しい順（↓）
            'environmentList' => new SortableList($environment, 'checks', [
                'target'  => fn ($check) => array_search($check->target, EnvironmentCheck::TARGETS, true),
                'current' => 'current_version',
                'latest'  => 'latest_version',
                'support' => 'support_until',
                'level'   => fn ($check) => array_search($check->level, array_keys(EnvironmentCheck::LEVEL_LABELS), true),
            ], ['target', 'asc']),
            'backupList'     => new SortableList($backups, 'backups', [
                'status' => fn ($backup) => $backup->statusLabel(),
                'total'  => 'total_bytes',
                'at'     => fn ($backup) => $backup->finished_at ?? $backup->started_at,
            ], ['at', 'desc']),
            'prunableList'   => new SortableList($prunable, 'prunable', [
                'label'    => fn ($item) => $prunable->search($item),
                'rule'     => 'rule',
                'rows'     => 'rows',
                'oldest'   => 'oldest',
                'prunable' => 'prunable',
            ], ['label', 'asc']),
            'fileList'       => new SortableList($files, 'files', [
                'label' => fn ($item) => $files->search($item),
                'bytes' => 'bytes',
                'files' => 'files',
            ], ['label', 'asc']),
            'environmentRun' => \App\Models\ScheduledTaskRun::where('task_key', 'environment:check')->latest('started_at')->latest('id')->first(),
            // 月1回のバックアップ（D-89）。残っている回と、最後の失敗（最新の成功より新しいもの）・作成中
            'backups'         => $backups,
            'backupRun'       => \App\Models\ScheduledTaskRun::where('task_key', 'backup:create')->latest('started_at')->latest('id')->first(),
            'backupNextRunAt' => app(\App\Services\Schedule\ScheduledTaskService::class)->nextRunAt('backup:create'),
            'machine'  => $status->machine(),
            'database' => $database,
            // ブログごとの内訳（件数は数えた値、容量は見積もり。D-71-08）。重いため、定期実行で計算した最新の結果を読む（D-71-09）
            'breakdown' => $status->latestBreakdown(),
            'wordpressTables' => $this->wordpressTables(),
            'others'   => $status->otherDatabases(),
            'queue'    => $status->queue(),
        ]);
    }

    /**
     * 月1回のバックアップのファイルをダウンロードする（D-89）。ダウンロードした印を付ける（全てのファイルで、その回をダウンロード済みにする）。
     * ファイルはサーバーの storage の中（ブラウザから直接は開けない）にあり、ログインした人だけがここから受け取れる
     */
    public function downloadBackup(\App\Models\Backup $backup, string $key, \App\Services\BackupService $service)
    {
        $path = $service->path($backup, $key);
        abort_if($path === null, 404);
        $service->markDownloaded($backup, $key);

        return response()->download($path, "blogos-backup-{$backup->name}-" . \App\Services\BackupService::FILES[$key]['file']);
    }

    /**
     * DB（BlogOS）のうち、取り込んだ WordPress のデータのテーブル（テーブル名 => 名前・WordPress側で削除済みの件数）。
     * 件数は全ブログの分（D-71-07）
     *
     * @return array<string, array{label: string, deleted: int}>
     */
    protected function wordpressTables(): array
    {
        return collect(\App\Support\DatabaseTables::wordpress())->map(fn (array $definition) => [
            'label'   => $definition['label'],
            'deleted' => $definition['model']::whereNotNull('wordpress_deleted_at')->count(),
        ])->all();
    }
}
