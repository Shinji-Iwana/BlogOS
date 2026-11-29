{{--
    ブログ情報の同期履歴（ブログの処理。URL は /blogs/histories。以前は DB確認画面の /database/blog-history-list。メニューの「履歴 → ブログ情報の同期履歴」。D-63-16・D-136-01）

    履歴は変更した項目ごとに1行（BLOGOS_DATABASE.md 8-2）。
    「変更のまとまり」が同じ行は、同時に起きた変更である。
--}}

@extends('layouts.app')

@section('content')

    <h1>ブログ情報の同期履歴 @include('partials.tip', ['tip' => "ブログの情報（BlogOS 側の情報と、WordPress のサイト設定）が変わった記録です。\n変わった項目ごとに1行で、「変更のまとまり」が同じ行は、同時に起きた変更です。"])</h1>


    @include('partials.history-last', ['label' => '最後の同期', 'at' => $latestSync?->started_at, 'result' => $latestSync?->status->label()])

    <section class="panel">
        <h2>BlogOS側の情報（blog_histories）</h2>
        @include('partials.history-count', ['paginator' => $histories])
        <div style="overflow-x:auto;">
            <table class="data">
                <thead>
                    <tr>
                        {{-- 列の並び：変更日時（更新日に当たる）は右端（D-139-01） --}}
                        <th>ブログ</th><th>項目</th><th>変更前</th><th>変更後</th>
                        <th>変更元</th><th>利用者</th><th>変更のまとまり</th><th>変更日時</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($histories as $history)
                        <tr>
                            <td>{{ $history->blog?->display_name }}</td>
                            <td>{{ $history->field }}</td>
                            <td>{{ \App\Support\UrlLink::html(\App\Support\DisplayTime::value($history->field, $history->old_value)) }}</td>
                            <td>{{ \App\Support\UrlLink::html(\App\Support\DisplayTime::value($history->field, $history->new_value)) }}</td>
                            <td>{{ $history->source->value }}</td>
                            <td>{{ $history->user?->name }}</td>
                            <td><small>{{ $history->change_set_id }}</small></td>
                            <td>{{ \App\Support\DisplayTime::format($history->changed_at) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8">記録はありません。</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $histories->links() }}
    </section>

    <section class="panel">
        <h2>WordPressのサイト設定（blog_setting_histories）</h2>
        @include('partials.history-count', ['paginator' => $settingHistories])
        <div style="overflow-x:auto;">
            <table class="data">
                <thead>
                    <tr>
                        {{-- 列の並び：変更日時（更新日に当たる）は右端（D-139-01） --}}
                        <th>ブログ</th><th>キー</th><th>項目</th><th>変更前</th><th>変更後</th>
                        <th>変更元</th><th>変更のまとまり</th><th>変更日時</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($settingHistories as $history)
                        <tr>
                            <td>{{ $history->blog?->display_name }}</td>
                            <td>{{ $history->setting?->key }}</td>
                            <td>{{ $history->field }}</td>
                            <td>{{ \App\Support\UrlLink::html(\App\Support\DisplayTime::value($history->field, $history->old_value)) }}</td>
                            <td>{{ \App\Support\UrlLink::html(\App\Support\DisplayTime::value($history->field, $history->new_value)) }}</td>
                            <td>{{ $history->source->value }}</td>
                            <td><small>{{ $history->change_set_id }}</small></td>
                            <td>{{ \App\Support\DisplayTime::format($history->changed_at) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8">記録はありません。</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $settingHistories->links() }}
    </section>

@endsection
