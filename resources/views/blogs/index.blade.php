{{--
    ブログ（画面の名前は以前「ブログ一覧」。D-166-02。ブログの処理。URL は /blogs。以前は DB確認画面の /database/blog-list。D-136-01）

    blogs の保存内容を表示する。サイト名などWordPressの設定は blog_settings にあり、詳細画面で表示する。
--}}

@extends('layouts.app')

@section('content')

    <h1>ブログ</h1>


    <p>登録件数：{{ $total }}件</p>

    {{-- 条件パネル・一覧パネルは、表示項目の設定で決める（一覧パネルの設定（歯車）のアイコン。D-153。docs/BLOGOS_UI.md 3-9） --}}
    @include('partials.flash')
    @include('partials.list.filter-panel', ['list' => $list])
    @include('partials.list.list-panel', ['list' => $list, 'title' => '一覧'])

@endsection
