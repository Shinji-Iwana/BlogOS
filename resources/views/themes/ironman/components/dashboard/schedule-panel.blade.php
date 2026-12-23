{{--
    定期実行のパネル（ironman のトップページ。D-206-01）。以前の「同期」「定期実行」「WordPress」の3つのパネルを1つにまとめたもの
    上に「全○件：正常○ ／ 注意○ ／ 要対応○」、その下に、WordPress との同期（以前の「同期」）・WordPress の更新の確認（以前の「WordPress」）・
    止まっている疑いと失敗した定期実行（以前の「定期実行」）を1行ずつ。パネルの判定と色は、行の中で一番悪い状態
    同期の行の値は id="sync-state"（partials/sync-poll が、実行中の表示を更新する）
    受け取る値：$panels（状態のパネル。key ごと）、$scheduleNotice（DashboardDataService::notices の scheduleNotice）
--}}
@php
    $rowOf = fn (array $panel, string $label) => ['label' => $label, 'value' => $panel['value'], 'state' => $panel['state'], 'note' => implode(' ／ ', $panel['lines']), 'id' => $panel['key'] === 'sync' ? 'sync-state' : null];
    $rows = [$rowOf($panels['sync'], 'WordPress との同期'), $rowOf($panels['wordpress'], 'WordPress の更新の確認')];
    if ($scheduleNotice['stopped']) {
        $rows[] = ['label' => '定期実行', 'value' => '停止の疑い', 'state' => 'error', 'note' => '26時間以上動いていません（cron を確認）', 'id' => null];
    }
    foreach ($scheduleNotice['failed'] as $failed) {
        $rows[] = ['label' => $failed, 'value' => '失敗', 'state' => 'error', 'note' => '', 'id' => null];
    }
    $total = count(\App\Support\ScheduledTasks::TASKS);
    $error = count(array_filter($rows, fn ($row) => $row['state'] === 'error'));
    $warn = count(array_filter($rows, fn ($row) => $row['state'] === 'warn'));
    $state = $error > 0 ? 'error' : ($warn > 0 ? 'warn' : 'ok');
@endphp
<section class="hud-panel hud-status-panel hud-schedule-panel" data-state="{{ $state }}">
    @include('themes.ironman.components.dashboard.panel-head', ['code' => 'SCHEDULE', 'label' => '定期実行', 'state' => $state])
    <p class="hud-hero-sub">
        全{{ $total }}件：正常 {{ max(0, $total - $error - $warn) }}
        @if ($warn > 0)／ <span class="text-warn">注意 {{ $warn }}</span>@endif
        @if ($error > 0)／ <span class="text-error">要対応 {{ $error }}</span>@endif
    </p>
    <ul class="hud-rows hud-task-rows">
        @foreach ($rows as $row)
            <li data-state="{{ $row['state'] }}">
                <span class="hud-row-dot"></span>
                <span class="hud-row-name">{{ $row['label'] }}@if ($row['note'] !== '')<small>{{ $row['note'] }}</small>@endif</span>
                <span class="hud-row-num" @if ($row['id']) id="{{ $row['id'] }}" @endif>{{ $row['value'] }}</span>
            </li>
        @endforeach
    </ul>
    <footer class="hud-panel-foot">
        <a href="{{ $panels['schedule']['url'] }}">定期実行履歴</a>
    </footer>
</section>
