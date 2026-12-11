{{--
    画面「定期実行」（定期実行の一覧。メニューの「設定 → 定期実行」。D-180-01。以前はメニューの下の階層から、定期実行ごとの設定のポップアップを開いた。D-63）
    13個の定期実行を、設定の値と一緒に共通の一覧の表で出す（全○件・15行でスクロール・見出しで並べ替え・ページ送り。partials/list/sortable-table）。
    列：定期実行（詳細の画面へのリンク）・有効・いつ・次回実行・前回実行・即時実行（右端。確認のポップアップを開くボタン。今すぐ実行できないものは「-」）。
    編集のアイコンは出さない（設定は詳細の画面から）。
--}}

@extends('layouts.app')

@section('content')

    <h1>定期実行 @include('partials.tip', ['tip' => "BlogOS が決まった時刻に自動で行う処理の一覧です。名前を押すと詳細の画面を開き、いつ・有効を変えられます。時刻は日本時間です。\n「即時実行」で、確認してから今すぐ実行します（料金がかかるものは、定期実行だけで動きます）。\n実行の記録は、メニューの「履歴 → 定期実行履歴」にあります。"])</h1>

    @include('partials.flash')

    <section class="panel list-panel">
    @include('partials.panel-title', ['title' => '一覧'])
    @include('partials.list.sortable-table', [
        'list'    => $list,
        'columns' => [
            ['heading' => '定期実行', 'key' => 'label'],
            ['heading' => '有効', 'key' => 'enabled'],
            ['heading' => 'いつ'],
            ['heading' => '次回実行', 'key' => 'next'],
            ['heading' => '前回実行', 'key' => 'last'],
            ['heading' => '即時実行'],
        ],
        'row'     => 'scheduled-tasks.partials.task-row',
    ])
    </section>

    {{-- 即時実行の確認のポップアップ（今すぐ実行できる定期実行ごとに1つ。D-180-02） --}}
    @foreach (\App\Support\ScheduledTasks::MENU as $runKey)
        @if (\App\Support\ScheduledTasks::get($runKey)['manual'])
            @include('scheduled-tasks.run-modal', ['taskKey' => $runKey])
        @endif
    @endforeach

@endsection
