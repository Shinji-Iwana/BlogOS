{{--
    記事の一覧（投稿・固定ページ）。DBから表示し、WordPress APIは呼ばない

    条件パネル・一覧パネル・変更履歴パネルの表は、表示項目の設定で決める（D-153。docs/BLOGOS_UI.md 3-9）。
    一覧の定義は App\Support\ListSettings\Definitions\PostList・PageList（ArticleList）。投稿と固定ページで設定を分ける。
    記事の企画のカテゴリごとの記事種類の表から開いたときの絞り込み（category_id・kind。D-83-01）は、「検索条件」の表に出す
--}}

@extends('layouts.app')

@section('content')

    <h1>{{ $type === 'posts' ? '投稿' : '固定ページ' }}一覧</h1>

    <p>
        <a href="{{ route('articles.index', ['type' => $type === 'posts' ? 'pages' : 'posts']) }}">{{ $type === 'posts' ? '固定ページ' : '投稿' }}一覧へ</a>
        / <a href="{{ route('drafts.index') }}">編集案一覧</a>
    </p>

    @include('partials.flash')

    <form method="POST" action="{{ route('drafts.store') }}" style="margin-bottom:10px;">
        @csrf
        @include('partials.selected-blog-field')
        <input type="hidden" name="article_type" value="{{ $type }}">
        <button type="submit">@include('partials.button-icon', ['to' => 'blogos'])新しい{{ $type === 'posts' ? '投稿' : '固定ページ' }}の編集案を作る</button>
    </form>

    {{-- 条件パネル：検索可にした項目だけ（1つもなければ出さない。D-153-06） --}}
    @include('partials.list.filter-panel', ['list' => $list])

    {{-- 一覧パネルと、その下の変更履歴パネル（D-153-12） --}}
    @include('partials.list.list-panel', ['list' => $list, 'before' => 'articles.partials.list-note'])

@endsection
