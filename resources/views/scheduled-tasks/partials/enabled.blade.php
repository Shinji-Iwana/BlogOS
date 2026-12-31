{{-- 定期実行の「有効 / 無効」の値（画面「定期実行」の一覧・詳細。D-180-01）。トグルボタンの形で出す（partials/toggle-state。D-219-01）。
     ブログごとに決めるものはブログの名前、止められないものは「止められません」を、括弧を付けずに下の行に添える。$row は ScheduledTaskController::taskRows() の1件 --}}
@include('partials.toggle-state', ['toggleState' => ['on' => (bool) $row['enabled'], 'note' => $row['enabledNote']]])
