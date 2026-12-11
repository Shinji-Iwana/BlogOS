{{-- 定期実行の「前回実行」の値（画面「定期実行」の一覧・詳細。D-180-01。設定のポップアップの scheduled-tasks/run-info と同じ情報）。$row は ScheduledTaskController::taskRows() の1件 --}}
@php
    $lastRun = $row['lastRun'];
@endphp
@if ($lastRun)
    <span @if ($lastRun->status === 'failed' || $lastRun->isStale()) class="schedule-run-failed" @endif>{{ $lastRun->statusLabel() }}</span><span class="text-muted">（{{ \App\Support\DisplayTime::format($lastRun->started_at, 'Y-m-d H:i') }} 開始 / {{ $lastRun->finished_at ? \App\Services\Schedule\ScheduledTaskService::duration($lastRun->duration_seconds) : '処理中' }}）</span>
@else
    まだ実行していません
@endif
