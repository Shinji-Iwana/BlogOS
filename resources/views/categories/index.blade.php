{{--
    カテゴリの一覧（D-53）

    親子の順に、名前・スラッグ・記事の数を並べる（D-143-04）。名前から、カテゴリの詳細（/categories/{id}）を開く。各カテゴリの更新（WordPress へ反映）は、詳細の編集のアイコンから。
    表は「一覧」のパネルに入れ、題名の行の右端の新規（＋）のアイコンから、カテゴリのポップアップを新規のモードで開いて、WordPress にカテゴリを作る（D-141-02。BLOGOS_UI 2-5）。
    新規のアイコンの左の DB のアイコンから、BlogOS の DB のカテゴリ（categories）の一覧を開く（D-143-03）。
    「条件」パネルで親カテゴリを指定すると、そのカテゴリと子・孫だけを出し、一覧のパネルの一番上に「絞り込み条件」の表を出す（D-145-01）。
    上のリンクは「子カテゴリ案」だけ（D-151-01。カテゴリの立ち上げは、ダッシュボード・記事の企画から開く）。
--}}

@extends('layouts.app')

@section('content')

    <h1>カテゴリ</h1>

    {{-- 子カテゴリ案（確認待ちの子カテゴリの案。D-149-02）。カテゴリの立ち上げのリンクは外した（D-151-01） --}}
    <p><a href="{{ route('categories.suggestions.index') }}">子カテゴリ案</a></p>

    @php $categoryCreateFailed = old('_form') === 'category-create' && $errors->any(); @endphp
    {{-- 新規のポップアップの誤りは、ポップアップの中に出す（D-128-03 と同じ） --}}
    @unless ($categoryCreateFailed)
        @include('partials.flash')
    @endunless

    {{-- 一覧のパネル。題名の行の右端に、DB（BlogOS の DB のカテゴリの一覧。D-143-03）と、新規（＋。カテゴリのポップアップを新規のモードで開く。D-141-02）のアイコン --}}
    {{-- 条件：親カテゴリで絞り込む（指定したカテゴリと、その子・孫だけを出す。初めて開いたときは指定なし。D-145-01） --}}
    <section class="panel">
    @include('partials.panel-title', ['title' => '条件'])
    <form method="GET" action="{{ route('categories.index') }}">
        <label>親カテゴリ
            <select name="parent">
                <option value="">（指定なし）</option>
                @foreach ($filterParents as $option)
                    <option value="{{ $option->id }}" @selected($parentFilter?->id === $option->id)>{{ str_repeat('　', $option->depth) }}{{ $option->depth > 0 ? '└ ' : '' }}{{ $option->name }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="btn-secondary">絞り込む</button>
    </form>
    </section>

    <section class="panel">
    {{-- DB のアイコン：親カテゴリで絞り込んでいるときは、BlogOS の DB のカテゴリの一覧も同じカテゴリと子・孫に絞って開く（branch。D-146-01） --}}
    @include('partials.panel-title', ['title' => '一覧', 'dbUrl' => route('database.blogos-db.index', ['table' => 'categories'] + ($parentFilter ? ['branch' => $parentFilter->id] : [])), 'dbTitle' => 'カテゴリ一覧', 'createModal' => 'category-create-modal'])
    {{-- 絞り込んだときは、一覧のパネルの一番上に、絞り込んだ項目名・値・「解除」ボタンの表を出す（D-145-01・D-147-01） --}}
    @include('partials.filter-conditions', ['conditions' => $parentFilter ? ['親カテゴリ' => ['value' => $parentFilter->pathName(), 'clear' => route('categories.index')]] : []])
    @php $categoryPage = \App\Support\ListPage::of($categories); @endphp
    @include('partials.history-count', ['paginator' => $categoryPage, 'order' => 'カテゴリの順'])
    <table class="data" style="width:100%;">
        <thead>
            <tr>
                <th>名前</th>
                <th>スラッグ</th>
                <th>記事</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($categoryPage as $category)
                <tr>
                    <td style="padding-left:{{ 4 + $category->depth * 20 }}px;">
                        @if ($category->depth > 0)<span class="text-muted">└ </span>@endif
                        {{-- 名前から、カテゴリの詳細を開く（D-143-05） --}}
                        <a href="{{ route('categories.show', ['id' => $category->id]) }}">{{ $category->name }}</a>
                    </td>
                    {{-- スラッグは、カテゴリの詳細と同じ形（読める形と、その下にカテゴリのページの URL。D-143-06） --}}
                    <td>{{ \App\Support\Slug::display($category->slug) }}@if ($category->link)<br>{{ \App\Support\UrlLink::html($category->link) }}@endif</td>
                    <td class="cell-num">{{ $category->posts_count }}</td>
                </tr>
            @empty
                <tr><td colspan="3">カテゴリがありません（同期すると取り込みます）。</td></tr>
            @endforelse
        </tbody>
    </table>
    {{ $categoryPage->links() }}
    </section>

    {{-- カテゴリのポップアップ（新規のモード）。子カテゴリ案の画面と共通の部品（D-152-01） --}}
    @include('categories.partials.create-modal', ['parents' => $parents])

@endsection
