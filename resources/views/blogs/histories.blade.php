{{--
    ブログ情報の同期履歴（ブログの処理。URL は /blogs/histories。以前は DB確認画面の /database/blog-history-list。メニューの「履歴 → ブログ情報の同期履歴」。D-63-16・D-136-01）

    履歴は変更した項目ごとに1行（BLOGOS_DATABASE.md 8-2）。
    「変更のまとまり」が同じ行は、同時に起きた変更である。
--}}

@extends('layouts.app')

@section('content')

    <h1>ブログ情報の同期履歴 @include('partials.tip', ['tip' => "ブログの情報（BlogOS 側の情報と、WordPress のサイト設定）が変わった記録です。\n変わった項目ごとに1行で、「変更のまとまり」が同じ行は、同時に起きた変更です。"])</h1>


    @include('partials.history-last', ['label' => '最後の同期', 'at' => $latestSync?->started_at, 'result' => $latestSync?->status->label()])

    {{-- 条件パネル・一覧パネルは、表示項目の設定で決める（一覧パネルの設定（歯車）のアイコン。D-153。docs/BLOGOS_UI.md 3-9） --}}
    @include('partials.flash')
    @include('partials.list.filter-panel', ['list' => $list])
    @include('partials.list.list-panel', ['list' => $list, 'title' => 'BlogOS側の情報（blog_histories）'])

    {{-- 条件パネル・一覧パネルは、表示項目の設定で決める（一覧パネルの設定（歯車）のアイコン。D-153。docs/BLOGOS_UI.md 3-9） --}}
    @include('partials.list.filter-panel', ['list' => $settingList])
    @include('partials.list.list-panel', ['list' => $settingList, 'title' => 'WordPressのサイト設定（blog_setting_histories）'])

@endsection
