{{--
    編集案一覧

    条件パネル・一覧パネル・変更履歴パネルの表は、表示項目の設定で決める（D-153。docs/BLOGOS_UI.md 3-9）。一覧の定義は App\Support\ListSettings\Definitions\DraftList。
    最初は状態が作業中・確認待ちのものだけ（状態の条件。条件パネルの状態の欄を選んだ状態にする）。上のリンク（searched=1）で、状態の条件なしにして、反映済み・破棄したものも出す（D-153-16）
--}}

@extends('layouts.app')

@section('content')

    <h1>編集案一覧</h1>

    <p>
        <a href="{{ route('articles.index', ['type' => 'posts']) }}">投稿一覧</a>
        / <a href="{{ route('push-operations.index') }}">WordPress反映履歴一覧</a>
        / <a href="{{ route('drafts.link-switch') }}">リンクの切り替え</a>
        / 
        @if ($includeClosed)
            <a href="{{ route('drafts.index') }}">作業中のものだけ表示する</a>
        @else
            <a href="{{ route('drafts.index', ['searched' => 1]) }}">反映済み・破棄したものも表示する</a>
        @endif
    </p>

    @include('partials.flash')

    {{-- 条件パネル：検索可にした項目だけ（1つもなければ出さない。D-153-06） --}}
    @include('partials.list.filter-panel', ['list' => $list])

    {{-- 一覧パネルと、その下の変更履歴パネル（D-153-12） --}}
    @include('partials.list.list-panel', ['list' => $list])

@endsection
