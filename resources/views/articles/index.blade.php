{{--
    記事の一覧（投稿・固定ページ）。DBから表示し、WordPress APIは呼ばない

    条件パネル・一覧パネル・履歴パネルの表は、表示項目の設定で決める（D-153。docs/BLOGOS_UI.md 3-9）。
    一覧の定義は App\Support\ListSettings\Definitions\PostList・PageList（ArticleList）。投稿と固定ページで設定を分ける。
    記事の企画のカテゴリごとの記事種類の表から開いたときの絞り込み（category_id・kind。D-83-01）は、「検索条件」の表に出す
    投稿一覧の一覧パネルの題名の行には、AI（OpenAI）のアイコン「企画」を置き、記事案一覧と同じ「記事の企画」のポップアップを開く（D-172-03）
    上のリンクに記事案一覧を出す（メニューの「記事」から外したため、ここから開く。D-173）
    「新しい投稿（固定ページ）の編集案を作る」は、画面「AIの実行：新規記事作成」を開く（記事の種類を選んでおく。D-189-01）
--}}

@extends('layouts.app')

@section('content')

    <h1>{{ $type === 'posts' ? '投稿' : '固定ページ' }}一覧</h1>

    <p>
        <a href="{{ route('articles.index', ['type' => $type === 'posts' ? 'pages' : 'posts']) }}">{{ $type === 'posts' ? '固定ページ' : '投稿' }}一覧</a>
        / <a href="{{ route('topics.index') }}">記事案一覧</a>
        / <a href="{{ route('drafts.index') }}">編集案一覧</a>
    </p>

    @php
        $planningFailed = $planning !== null && old('_form') === 'topic-planning' && $errors->any();
    @endphp
    {{-- 「企画」のポップアップの誤りは、ポップアップの中に出す（D-128-03 と同じ） --}}
    @unless ($planningFailed)
        @include('partials.flash')
    @endunless

    {{-- 新しい記事：画面「AIの実行：新規記事作成」を開くだけ（記事の種類を選んでおく。アイコンは付けない。D-189-01。以前は押すとすぐ空の編集案を作った） --}}
    <p style="margin-bottom:10px;"><a href="{{ route('ai.generations.create', ['mode' => 'new_article', 'target_type' => $type === 'posts' ? '投稿' : '固定ページ']) }}" class="button-link">新しい{{ $type === 'posts' ? '投稿' : '固定ページ' }}の編集案を作る</a></p>

    {{-- 条件パネル：検索可にした項目だけ（1つもなければ出さない。D-153-06） --}}
    @include('partials.list.filter-panel', ['list' => $list])

    {{-- 一覧パネルと、その下の履歴パネル（D-153-12） --}}
    {{-- 投稿一覧の一覧パネルには、記事の企画の「企画」のアイコンを置く（記事案一覧と同じポップアップ。D-172-03） --}}
    @include('partials.list.list-panel', ['list' => $list, 'before' => 'articles.partials.list-note'] + ($planning !== null ? ['aiModal' => 'topic-planning-modal', 'aiTitle' => '企画'] : []))

    @if ($planning !== null)
        {{-- 記事の「企画」のポップアップ（AI のモード）。記事案一覧と共通の部品。ironman のパネルの切り抜きに閉じ込められないよう、パネルの外に置く --}}
        @include('topics.partials.planning-modal', $planning)
    @endif

@endsection
