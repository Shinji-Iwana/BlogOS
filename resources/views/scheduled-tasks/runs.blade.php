{{--
    定期実行履歴（scheduled_task_runs。メニューの「履歴 → 定期実行履歴」。D-63-08）
    定期実行ごとにしぼり込める（条件パネルの「内容」。以前は画面「定期実行」の下の「実行の記録」と、各行の「記録を見る」）。
    条件パネル・一覧パネルは、表示項目の設定で決める（D-153。App\Support\ListSettings\Definitions\ScheduledTaskRunList）
--}}

@extends('layouts.app')

@section('content')

    @php
        use App\Support\ScheduledTasks;
    @endphp

    <h1>定期実行履歴 @include('partials.tip', ['tip' => "定期実行と、メニューの「設定 → 即時実行」で実行した記録です。定期実行ごとにしぼり込めます。\n実行の記録は、1年で削除します。"])</h1>


    @include('partials.history-last', ['label' => '最後の実行', 'at' => $latest?->started_at, 'result' => $latest ? (ScheduledTasks::get($latest->task_key) ? ScheduledTasks::menuLabel($latest->task_key) : $latest->label()) . ' / ' . $latest->statusLabel() : null])

    {{-- 条件パネル・一覧パネルは、表示項目の設定で決める（一覧パネルの設定（歯車）のアイコン。D-153。docs/BLOGOS_UI.md 3-9）。
         以前の「定期実行」の絞り込みは、条件パネルの「内容」（選ぶ欄。メニューと同じ順）にした --}}
    @include('partials.flash')
    @include('partials.list.filter-panel', ['list' => $list])
    @include('partials.list.list-panel', ['list' => $list, 'title' => '実行の記録'])

    <section class="panel">
    <h2>件数の意味</h2>
    <ul class="text-muted">
        @foreach (ScheduledTasks::MENU as $key)
            <li>{{ ScheduledTasks::menuLabel($key) }}：{{ ScheduledTasks::get($key)['counts'] }}</li>
        @endforeach
    </ul>
    </section>

@endsection
