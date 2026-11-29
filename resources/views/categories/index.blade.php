{{--
    カテゴリの一覧（D-53）

    親子の順に、名前・スラッグ・記事の数を並べる（D-143-04）。名前から、カテゴリの詳細（/categories/{id}）を開く。各カテゴリの更新（WordPress へ反映）は、詳細の編集のアイコンから。
    表は「一覧」のパネルに入れ、題名の行の右端の新規（＋）のアイコンから、カテゴリのポップアップを新規のモードで開いて、WordPress にカテゴリを作る（D-141-02。BLOGOS_UI 2-5）。
    新規のアイコンの左の DB のアイコンから、BlogOS の DB のカテゴリ（categories）の一覧を開く（D-143-03）。
    「条件」パネルで親カテゴリを指定すると、そのカテゴリと子・孫だけを出し、一覧のパネルの一番上に「絞り込み条件」の表を出す（D-145-01）。
    新しいカテゴリを記事の案と合わせて作るときは「カテゴリの立ち上げ」から。
--}}

@extends('layouts.app')

@section('content')

    <h1>カテゴリ</h1>

    {{-- 子カテゴリ案（確認待ちの子カテゴリの案。D-149-02）と、カテゴリの立ち上げ。並べるリンクは「 / 」でつなぐ（BLOGOS_UI 3-4） --}}
    <p><a href="{{ route('categories.suggestions.index') }}">子カテゴリ案</a> / <a href="{{ route('launches.index') }}">カテゴリの立ち上げ（新しいカテゴリを作る）</a></p>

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

    {{-- カテゴリのポップアップ（新規のモード。送るボタン「登録」は WordPress を変える。BLOGOS_UI 4-2・4-4）。項目と並びは、カテゴリの編集のポップアップと同じ。
         ironman のパネルの切り抜きに閉じ込められないよう、パネルの外に置く --}}
    <div id="category-create-modal" class="blog-switch-modal site-modal" data-modal-mode="create" @if ($categoryCreateFailed) data-modal-autoopen @endif>
        <div class="blog-switch-dialog">
            @include('partials.modal-title', ['title' => 'カテゴリ'])

            @if ($categoryCreateFailed)
                <ul class="text-error">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            @endif

            <form method="POST" action="{{ route('categories.store') }}" id="category-create-form">
                @csrf
                @include('partials.selected-blog-field')
                <input type="hidden" name="_form" value="category-create">

                <label class="modal-field">
                    <span class="modal-label">親カテゴリ</span>
                    {{-- 選択肢は、一覧と同じ親子の順（D-141-01） --}}
                    <select name="values[parent]">
                        @include('categories.partials.parent-options', ['parents' => $parents, 'selected' => old('values.parent', 0)])
                    </select>
                </label>
                {{-- 名前とスラッグは、左右に半分ずつ（狭い画面では縦。D-104-01） --}}
                <div class="modal-field-row">
                    <label class="modal-field">
                        <span class="modal-label">名前</span>
                        <input type="text" name="values[name]" value="{{ old('values.name') }}" required>
                    </label>
                    <label class="modal-field">
                        <span class="modal-label">スラッグ</span>
                        <input type="text" name="values[slug]" value="{{ old('values.slug') }}" placeholder="空なら WordPress が名前から決める">
                    </label>
                </div>
                <label class="modal-field">
                    <span class="modal-label">説明</span>
                    <textarea name="values[description]" rows="3">{{ old('values.description') }}</textarea>
                </label>

                <p><label><input type="checkbox" name="approved" value="1" @checked($categoryCreateFailed && old('approved'))> このカテゴリをWordPressに作ることを承認します</label></p>
                <div class="blog-switch-actions">
                    @include('partials.modal-submit', ['mode' => \App\Support\ModalMode::CREATE, 'submitIcon' => \App\Support\ButtonIcon::WORDPRESS])
                    <button type="button" class="btn-secondary" data-modal-close>キャンセル</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // 新規のポップアップの「登録」は、「承認します」が入るまで押せない（編集のポップアップと同じ。サーバーでも確かめる）
        (function () {
            const form = document.getElementById('category-create-form');
            const submit = form.querySelector('[data-modal-submit]');
            const approved = form.querySelector('[name="approved"]');
            const update = () => { submit.disabled = ! approved.checked; };
            approved.addEventListener('change', update);
            update();
        })();
    </script>

@endsection
