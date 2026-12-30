{{--
    定期実行のパネル（ironman のトップページ。D-206-01・D-211-01）。
    AI の稼働状況の「同期」が数える裏の処理の詳しい版。処理は定期実行の13件の種類ごとにまとめ、3つを
    実行中 → 待機中 → 失敗 → 要対応 → それ以外（新しい順）で出す（App\Services\Dashboard\ScheduleRowsService）。
    中身（components/dashboard/schedule-panel-body）は、開いている間、アークリアクターと同じ 10秒ごとの読み直し
    （api.reactor.status の schedule）で入れ替える（js/dashboard/schedule.js）
    受け取る値：$schedule（ScheduleRowsService::build の結果）、$panels（状態のパネル。key ごと。履歴へのリンク）、$sync（選択中のブログの同期の状態。running・queued・idle）
--}}
<section class="hud-panel hud-status-panel hud-schedule-panel" data-state="{{ $schedule['state'] }}" data-sync="{{ $sync }}">
    @include('themes.ironman.components.dashboard.schedule-panel-body', ['schedule' => $schedule, 'url' => $panels['schedule']['url']])
</section>
