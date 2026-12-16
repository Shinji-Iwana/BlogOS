{{--
    タイトル・メタディスクリプションの改善の候補（D-36）
--}}

@extends('layouts.app')

@section('content')

    <h1>タイトル・メタディスクリプションの改善の候補</h1>

    <p><a href="{{ route('analytics.index') }}">分析</a></p>

    <p class="text-muted">
        公開中の記事 {{ $total }}件のうち、ルールに合わない点がある記事は {{ $withIssues }}件です
        （品質基準 writing.md 3-1・3-2、ブログ別の定義のタイトルの型）。
        Search Console の指標は {{ $from->toDateString() }}〜{{ $to->toDateString() }}（90日）です。
        「取りこぼし」は、掲載順位ごとのクリック率の目安と比べて足りないクリックの数の目安で、多い記事ほどタイトル・メタディスクリプションを直す効果が大きいと考えられます（目安は大まかな値です）。
        表示回数が 0 の記事は、Google にインデックスされていない可能性があります。
    </p>

    {{-- 一覧のパネル（全○件・表・ページ送りをパネルの中に置く。D-142-01。共通の表（見出しでの並べ替え）。D-193-04。BLOGOS_UI 3-8） --}}
    <section class="panel">
    @include('partials.panel-title', ['title' => '一覧'])
    @include('partials.list.sortable-table', [
        'list'    => $rows,
        'columns' => [['heading' => 'タイトル', 'key' => 'title'], ['heading' => '文字数', 'key' => 'length'], ['heading' => 'メインキーワード', 'key' => 'keyword'],
            ['heading' => '表示回数', 'key' => 'impressions'], ['heading' => 'クリック', 'key' => 'clicks'], ['heading' => 'クリック率', 'key' => 'ctr'],
            ['heading' => '平均順位', 'key' => 'position'], ['heading' => '取りこぼし', 'key' => 'missed'], ['heading' => 'ルールに合わない点', 'key' => 'issues']],
        'row'     => 'articles.partials.title-row',
        'empty'   => '公開中の記事はありません。',
    ])
    </section>

@endsection
