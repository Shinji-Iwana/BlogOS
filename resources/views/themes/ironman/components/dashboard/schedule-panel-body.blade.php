{{--
    定期実行のパネルの中身（D-211-01）。トップページを描くときと、10秒ごとの読み直し（api.reactor.status の schedule.html）で使う
    ・上に「全13件：正常○ / 注意○ / 要対応○」（13件全体の最後の結果で数える。止まっている疑いは要対応に数え、文で出す）
    ・行は3つ。右に状態（実行中・待機中・失敗・要対応・成功など）、下に時刻と補足。点の色は、実行中は青（点滅）・待機中は金、それ以外は最後の結果
    受け取る値：$schedule（ScheduleRowsService::build の結果）、$url（定期実行履歴）
--}}
@include('themes.ironman.components.dashboard.panel-head', ['code' => 'SCHEDULE', 'label' => '定期実行', 'state' => $schedule['state']])
<p class="hud-hero-sub">
    全{{ $schedule['total'] }}件：正常 {{ max(0, $schedule['total'] - $schedule['error'] - $schedule['warn'] + ($schedule['stopped'] ? 1 : 0)) }}
    @if ($schedule['warn'] > 0) / <span class="text-warn">注意 {{ $schedule['warn'] }}</span>@endif
    @if ($schedule['error'] > 0) / <span class="text-error">要対応 {{ $schedule['error'] }}</span>@endif
    @if ($schedule['stopped']) / <span class="text-error">停止の疑い（26時間以上動いていません）</span>@endif
</p>
<ul class="hud-rows hud-task-rows">
    @foreach ($schedule['shown'] as $row)
        <li data-state="{{ $row['state'] }}" data-run="{{ $row['kind'] }}" data-task="{{ $row['key'] }}">
            <span class="hud-row-dot"></span>
            <span class="hud-row-name">{{ $row['label'] }}<small>{{ $row['note'] }}</small></span>
            <span class="hud-row-num">{{ $row['value'] }}</span>
        </li>
    @endforeach
</ul>
<footer class="hud-panel-foot">
    <a href="{{ $url }}">定期実行履歴</a>
</footer>
