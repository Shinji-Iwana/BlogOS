{{--
    カテゴリの一覧（D-53）

    条件パネル・一覧パネルの表は、表示項目の設定で決める（一覧パネルの設定（歯車）のアイコンのポップアップ。D-153。docs/BLOGOS_UI.md 3-9）。
    一覧の定義は App\Support\ListSettings\Definitions\CategoryList（行：選択中のブログのカテゴリ。並べ替えていないときは親子の順）。
    最初の設定は ID・親カテゴリ・名前・スラッグ・記事（記事の数）。ID から、カテゴリの詳細（/categories/{id}）を開く。各カテゴリの更新（WordPress へ反映）は、詳細の編集のアイコンから。
    一覧のパネルの題名の行の右端は、新規（＋。カテゴリのポップアップを新規のモードで開いて、WordPress にカテゴリを作る。D-141-02）→ AI（OpenAI。ツールチップ「企画」。子カテゴリ案一覧と同じ「子カテゴリの企画」のポップアップ。D-155-02）→ DB（BlogOS の DB のカテゴリの一覧。検索条件を引き継ぐ。D-143-03・D-153-12）→ 設定（歯車）。
    一覧のパネルの下に、履歴パネル（検索条件に合うカテゴリの変更履歴。partials/list/list-panel が出す。D-153-12）。
    上のリンクは「子カテゴリ案一覧」と「カテゴリごとのアイキャッチ」（D-151-01・D-188-02。カテゴリの立ち上げは、なくした。D-157-02）。
--}}

@extends('layouts.app')

@section('content')

    <h1>カテゴリ</h1>

    {{-- 子カテゴリ案（確認待ちの子カテゴリの案。D-149-02）・カテゴリごとのアイキャッチ（D-188-02） --}}
    <p><a href="{{ route('categories.suggestions.index') }}">子カテゴリ案一覧</a> / <a href="{{ route('images.eyecatches') }}">カテゴリごとのアイキャッチ</a></p>

    @php
        $categoryCreateFailed = old('_form') === 'category-create' && $errors->any();
        $planningFailed = old('_form') === 'category-planning' && $errors->any();
    @endphp
    {{-- 新規・企画のポップアップの誤りは、ポップアップの中に出す（D-128-03 と同じ） --}}
    @unless ($categoryCreateFailed || $planningFailed)
        @include('partials.flash')
    @endunless

    {{-- 条件パネル：検索可にした項目だけ（1つもなければ出さない。D-153-06） --}}
    @include('partials.list.filter-panel', ['list' => $list])

    @include('partials.list.list-panel', [
        'list'        => $list,
        'createModal' => 'category-create-modal',
        'dbUrl'       => route('database.blogos-db.index', ['table' => 'categories']),
        'dbTitle'     => 'カテゴリ一覧',
        'aiModal'     => 'category-planning-modal',
        'aiTitle'     => '企画',
    ])

    {{-- カテゴリのポップアップ（新規のモード）。子カテゴリ案の画面と共通の部品（D-152-01） --}}
    @include('categories.partials.create-modal', ['parents' => $parents])

    {{-- 子カテゴリの「企画」のポップアップ（AI のモード）。子カテゴリ案一覧と共通の部品（D-155-02） --}}
    @include('categories.suggestions.partials.planning-modal')

@endsection
