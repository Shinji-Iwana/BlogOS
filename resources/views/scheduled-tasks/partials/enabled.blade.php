{{-- 定期実行の「有効」の値（画面「定期実行」の一覧・詳細。D-180-01）。ブログごとに決めるものはブログの名前、止められないものは「（止められません）」を添える。$row は ScheduledTaskController::taskRows() の1件 --}}
{{ $row['enabled'] ? '有効' : '無効' }}@if ($row['enabledNote'] !== null)<span class="text-muted">（{{ $row['enabledNote'] }}）</span>@endif
