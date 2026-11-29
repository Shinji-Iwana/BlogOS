{{--
    カテゴリの一覧（D-53）

    親子の順に、名前・説明・スラッグ・記事の数を並べる。各カテゴリの更新（WordPress へ反映）は「編集」から。
    表は「一覧」のパネルに入れ、題名の行の右端の新規（＋）のアイコンから、カテゴリのポップアップを新規のモードで開いて、WordPress にカテゴリを作る（D-141-02。BLOGOS_UI 2-5）。
    新しいカテゴリを記事の案と合わせて作るときは「カテゴリの立ち上げ」から。
--}}

@extends('layouts.app')

@section('content')

    <h1>カテゴリ</h1>

    <p>
        <a href="{{ route('launches.index') }}">カテゴリの立ち上げ（新しいカテゴリを作る）</a>
        / <a href="{{ route('wordpress.records.index', ['table' => 'categories']) }}">DBの値と変更履歴</a>
    </p>

    @php $categoryCreateFailed = old('_form') === 'category-create' && $errors->any(); @endphp
    {{-- 新規のポップアップの誤りは、ポップアップの中に出す（D-128-03 と同じ） --}}
    @unless ($categoryCreateFailed)
        @include('partials.flash')
    @endunless

    <p class="text-muted">
        名前・説明・スラッグ・親カテゴリは「編集」から変え、承認して WordPress へ反映します。
        スラッグを変えると、カテゴリのページと、そのカテゴリ・子カテゴリの全記事の URL が変わります（編集の画面で警告し、確認します）。
        説明は、今のブログのテーマ（Theme-SI-Original）ではカテゴリのページに表示していません。AIOSEO の設定によっては、カテゴリのページの検索結果の説明文に使われます。BlogOS では、教材を AI で調べるときの手がかりに使います。
    </p>

    {{-- 一覧のパネル。題名の行の右端の新規（＋）のアイコンで、カテゴリのポップアップを新規のモードで開く（D-141-02） --}}
    <section class="panel">
    @include('partials.panel-title', ['title' => '一覧', 'createModal' => 'category-create-modal'])
    @php $categoryPage = \App\Support\ListPage::of($categories); @endphp
    @include('partials.history-count', ['paginator' => $categoryPage, 'order' => 'カテゴリの順'])
    <table class="data" style="width:100%;">
        <thead>
            <tr>
                <th>名前</th>
                <th>説明</th>
                <th>スラッグ</th>
                <th>記事</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($categoryPage as $category)
                <tr>
                    <td style="padding-left:{{ 4 + $category->depth * 20 }}px;">
                        @if ($category->depth > 0)<span class="text-muted">└ </span>@endif
                        @if ($category->link)
                            <a href="{{ $category->link }}" target="_blank">{{ $category->name }}</a>
                        @else
                            {{ $category->name }}
                        @endif
                    </td>
                    <td>
                        @if (filled($category->description))
                            {{ \Illuminate\Support\Str::limit(strip_tags((string) $category->description), 80) }}
                        @else
                            <span class="text-faint">（未設定）</span>
                        @endif
                    </td>
                    <td>{{ \App\Support\Slug::display($category->slug) }}</td>
                    <td class="cell-num">{{ $category->posts_count }}</td>
                    <td style="white-space:nowrap;"><a href="{{ route('terms.edit', ['type' => 'categories', 'id' => $category->id]) }}">編集</a></td>
                </tr>
            @empty
                <tr><td colspan="5">カテゴリがありません（同期すると取り込みます）。</td></tr>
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
                        @include('terms.partials.parent-options', ['parents' => $parents, 'selected' => old('values.parent', 0)])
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
