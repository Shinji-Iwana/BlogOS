{{--
    PageSpeed Insights詳細（記事ごと。D-195-01）。URL は /articles/{type}/{id}/pagespeed
    投稿詳細・固定ページ詳細の「ページの速さ（PageSpeed Insights）」パネルの「詳細」ボタンで開く。

    以前は投稿詳細・固定ページ詳細にあった次の4つのパネルを、そのままこの画面に移した。
    ・ページの速さ（PageSpeed Insights）：円グラフ・表・PageSpeed Insights情報へのリンク・今すぐ測定（D-78）
    ・PageSpeed Insights測定履歴：共通の一覧パネル（一覧の定義は ArticlePageSpeedRunList。D-194-03）
    ・携帯：合格しなかった項目／デスクトップ：合格しなかった項目：端末ごとの最新の結果の共通の表（D-194-04）
--}}

@extends('layouts.app')

@section('content')

    <h1>PageSpeed Insights：{{ $article->title_raw ?: '（タイトルなし）' }}</h1>

    <p><a href="{{ route('articles.show', ['type' => $type, 'id' => $article->id]) }}">{{ $isPost ? '投稿詳細' : '固定ページ詳細' }}</a></p>

    @include('partials.flash')

    {{-- ページの速さ（PageSpeed Insights。D-78）：携帯・デスクトップの最新の結果・今すぐ測定（測定の記録と合格しなかった項目は、下のパネル。D-194-03・D-194-04） --}}
    <section class="panel">
    <h2>ページの速さ（PageSpeed Insights） @include('partials.tip', ['tip' => "PageSpeed Insights で測った、この記事の表示の速さなどです（定期実行で毎週。下の「今すぐ測定」でも測れます）。\nGoogle は携帯の表示で評価するため、携帯の結果を主に見てください。試しに開いた値は、測るたびに数点ぶれます。"])</h2>
    @if ($pagespeed['mobile'] || $pagespeed['desktop'])
        {{-- 表の上に、4つの区分 × 携帯・デスクトップの点数の円グラフ（D-78-09） --}}
        @include('pagespeed.gauges', ['runs' => ['携帯' => $pagespeed['mobile'], 'デスクトップ' => $pagespeed['desktop']]])
        {{-- 合格しなかった項目は、下の端末ごとのパネルで出す（D-194-04） --}}
        @include('pagespeed.scores', ['runs' => ['携帯' => $pagespeed['mobile'], 'デスクトップ' => $pagespeed['desktop']], 'withoutAudits' => true])
    @else
        <p>まだ測っていません。</p>
    @endif

    <form method="POST" action="{{ route('pagespeed.measure') }}" class="filter-actions">
        @csrf
        @include('partials.selected-blog-field')
        <input type="hidden" name="type" value="{{ $type }}">
        <input type="hidden" name="id" value="{{ $article->id }}">
        <a href="{{ route('pagespeed.index') }}">PageSpeed Insights情報</a>
        <button type="submit" class="btn-secondary">@include('partials.button-icon', ['to' => 'blogos'])今すぐ測定</button>
    </form>
    </section>

    {{-- PageSpeed Insights測定履歴：この記事の測定の記録。共通の一覧パネル（一覧の定義は ArticlePageSpeedRunList。D-194-03） --}}
    @include('partials.list.list-panel', [
        'list'    => $pagespeedRunList,
        'title'   => 'PageSpeed Insights測定履歴',
        'dbUrl'   => route('database.blogos-db.index', ['table' => 'pagespeed_runs']),
        'dbTitle' => 'PageSpeed Insightsの測定',
    ])

    {{-- 携帯・デスクトップの合格しなかった項目：端末ごとの最新の結果の共通の表（D-194-04） --}}
    @foreach ($auditLists as $auditList)
        <section class="panel">
        <h2>{{ $auditList['label'] }}：合格しなかった項目</h2>
        <p class="text-muted">@if ($auditList['run'])最新の測定（{{ \App\Support\DisplayTime::format($auditList['run']->started_at, 'Y-m-d H:i') }}）の結果です。点数は 0〜100（90 以上で合格）。@else まだ測っていません。@endif</p>
        @include('partials.list.sortable-table', [
            'list'    => $auditList['list'],
            'columns' => [['heading' => '区分', 'key' => 'category'], ['heading' => '項目', 'key' => 'title'], ['heading' => '値', 'key' => 'value'], ['heading' => '点数', 'key' => 'score']],
            'row'     => 'articles.partials.audit-row',
        ])
        </section>
    @endforeach

@endsection
