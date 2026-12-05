{{--
    Googleとの同期履歴（google_fetch_runs と、保存している行数。メニューの「履歴 → Googleとの同期履歴」。D-63-19）

    以前は画面「Google連携」の下の欄。Googleアカウントの接続と対応先は、メニューの「設定 → Google」のポップアップ（google/modals）。
--}}

@extends('layouts.app')

@section('content')

    <h1>Googleとの同期履歴 @include('partials.tip', ['tip' => "選択中のブログの、Google（GA4・Search Console・AdSense）からデータを取得した記録と、保存しているデータの行数です。"])</h1>


    @include('partials.history-last', ['label' => '最後の取得', 'at' => $latest?->started_at, 'result' => $latest ? $latest->service->label() . ' / ' . $latest->status->label() : null])

    @include('partials.flash')

    {{-- 条件パネル・一覧パネルは、表示項目の設定で決める（一覧パネルの設定（歯車）のアイコン。D-153。docs/BLOGOS_UI.md 3-9） --}}
    @include('partials.list.filter-panel', ['list' => $list])
    @include('partials.list.list-panel', ['list' => $list, 'title' => '取得の記録'])

    <section class="panel">
    <h2>保存している行数</h2>
    <ul>
        @foreach ($counts as $table => $count)
            <li>{{ $table }}：{{ number_format($count) }}</li>
        @endforeach
    </ul>
    </section>

@endsection
