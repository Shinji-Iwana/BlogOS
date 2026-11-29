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

    <section class="panel">
    <h2>ログインの記録</h2>
    @include('partials.history-count', ['paginator' => $histories])
    <div style="overflow-x:auto;">
        <table class="data">
            <thead>
                <tr>
                    <th>日時</th>
                    <th>結果</th>
                    <th>メールアドレス</th>
                    <th>利用者</th>
                    <th>IPアドレス</th>
                    <th>ブラウザ</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($histories as $history)
                    <tr>
                        <td>{{ \App\Support\DisplayTime::format($history->occurred_at) }}</td>
                        <td>
                            @switch ($history->event)
                                @case (\App\Enums\LoginEvent::LoginSucceeded)
                                    ログイン成功
                                    @break
                                @case (\App\Enums\LoginEvent::LoginFailed)
                                    <strong>ログイン失敗</strong>
                                    @break
                                @case (\App\Enums\LoginEvent::LoginLocked)
                                    <strong>ログイン停止中の試行</strong>
                                    @break
                                @case (\App\Enums\LoginEvent::Logout)
                                    ログアウト
                                    @break
                            @endswitch
                        </td>
                        <td>{{ $history->email }}</td>
                        <td>{{ $history->user?->name }}</td>
                        <td>{{ $history->ip_address }}</td>
                        <td>{{ $history->user_agent }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">記録はありません。</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $histories->links() }}
    </section>

@endsection
