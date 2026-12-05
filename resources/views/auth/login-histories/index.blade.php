{{--
    ログイン履歴（ログインの処理。URL は /login/histories。以前は DB確認画面の /database/login-histories。メニューの「履歴 → ログイン履歴」。D-63-13・D-136-01）

    login_histories に記録された、ログインの成功・失敗とログアウトを新しい順に表示する。
    心当たりのない成功や、繰り返しの失敗がないかを確認するための画面
    （BLOGOS_DECISIONS.md D-17-03）。
--}}

@extends('layouts.app')

@section('content')

    <h1>ログイン履歴 @include('partials.tip', ['tip' => "BlogOS へのログインの成功・失敗と、ログアウトの記録です。\n心当たりのないログインの成功や、繰り返しのログインの失敗がないかを確かめるために使います。"])</h1>


    @include('partials.history-last', ['label' => '最後の記録', 'at' => $latest?->occurred_at, 'result' => match ($latest?->event) {
        \App\Enums\LoginEvent::LoginSucceeded => 'ログイン成功',
        \App\Enums\LoginEvent::LoginFailed => 'ログイン失敗',
        \App\Enums\LoginEvent::LoginLocked => 'ログイン停止中の試行',
        \App\Enums\LoginEvent::Logout => 'ログアウト',
        default => null,
    }])

    {{-- 条件パネル・一覧パネルは、表示項目の設定で決める（一覧パネルの設定（歯車）のアイコン。D-153。docs/BLOGOS_UI.md 3-9） --}}
    @include('partials.flash')
    @include('partials.list.filter-panel', ['list' => $list])
    @include('partials.list.list-panel', ['list' => $list, 'title' => 'ログインの記録'])

@endsection
