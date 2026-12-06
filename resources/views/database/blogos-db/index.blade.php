{{--
    BlogOS の DB のテーブルの一覧（DB確認画面。D-80）。
    条件パネル・一覧パネルは、表示項目の設定で決める（テーブルごと。一覧パネルの設定（歯車）のアイコンのポップアップ。D-153。docs/BLOGOS_UI.md 3-9）。
    一覧の定義は App\Support\ListSettings\Definitions\BlogosDbList。最初の設定は、今の一覧の列（見出しは列名）と、今の文字の絞り込みの列を検索可にしたもの。
    選択中のブログで絞ること・関連のパネルからの column=value・カテゴリの子・孫（branch）は、一覧パネルの「検索条件」の表に、いつもの条件として出す。
    長い文章の列も全文を出す（D-155-01）。秘密の値は「****（説明）」と出す（値を出さない列は、表示項目に選べない）
--}}

@extends('layouts.app')

@section('content')

    <h1>@include('partials.db-title-icon', ['to' => \App\Support\ButtonIcon::BLOGOS]){{ $label ? "{$label}（{$table}）" : $table }}</h1>

    {{-- どのテーブルの一覧も、XServer情報の DB の一覧から開くため、上のリンク「XServer情報」を出す（WordPress の DB のテーブルの画面と同じ文言。D-131-02。末尾の「へ」は外した。D-159-04） --}}
    <p><a href="{{ route('server.index') }}">XServer情報</a></p>

    @include('partials.flash')

    {{-- 条件パネル：検索可にした項目だけ（1つもなければ出さない。D-153-06） --}}
    @include('partials.list.filter-panel', ['list' => $list])

    @include('partials.list.list-panel', ['list' => $list])

@endsection
