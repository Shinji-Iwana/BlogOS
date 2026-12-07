{{--
    タグの詳細と、情報の更新・削除（WordPressへ反映する。WORDPRESS_API 21-3・22章）。URL は /tags/{id}（D-161-01。カテゴリ詳細 categories/show と同じ形。以前は /terms/tags/{id}/edit）

    「詳細」パネル（項目名と値の表）の題名の行の右端に、編集（鉛筆）・削除（ごみ箱）・DB（円柱）のアイコンを置く（モード → DB の順。D-153-01。BLOGOS_UI 2-5）。
    ・編集：編集のポップアップ。画面を開いた時点の値を base として送り、反映の直前にWordPressの最新の値と比べて競合を確認する。
      スラッグを変えるとタグのページの URL が変わるため、スラッグの入力が今の値から変わったときだけ、警告と確認のチェックを出す（D-53・D-128-02）。
      （カテゴリと違い、記事の URL にはタグのスラッグが入らないため、記事の URL の件数は出さない）
      「承認します」が入っていないとき、またはスラッグの確認のチェックが出ていて入っていないときは、「更新」を押せない（サーバーでも確かめる）。
      入力の誤りや反映できなかったときは、ポップアップを開いたままにして誤りを出す（_form。D-128-03）。送り先は PUT /tags/{id}（tags.update）
    ・削除：共通の削除のポップアップ（partials/delete-modal。D-125-01）。確認のため WordPress ID を入力させる（D-128-04）。送り先は DELETE /tags/{id}（tags.destroy）
    ・DB：BlogOS の DB のタグ（tags）の詳細を開く。ツールチップは「DB（タグ詳細）」。WordPress 側で削除済みで編集・削除のアイコンを出さないときも出す

    「詳細」パネルの下の「関連記事」パネルに、このタグが付いた投稿の一覧を出す（カテゴリ詳細の関連記事と同じ部品。一覧の定義は App\Support\ListSettings\Definitions\TagArticleList）。
    ページ送りのある表のため、設定（歯車）に加えて DB のアイコンも出す（D-160-03。BlogOS の DB の投稿の一覧を、この投稿の ID の集まりで開く）。条件パネル・変更履歴パネルは出さない。
--}}

@extends('layouts.app')

@section('content')

    @php
        $label = \App\Services\Push\TermPushService::label($record);
        $fieldLabels = ['name' => '名前', 'slug' => 'スラッグ', 'description' => '説明'];
        $order = ['name', 'slug', 'description'];
        $termEditFailed = old('_form') === 'term-edit' && $errors->any();
    @endphp

    <h1>タグ：{{ $label }}</h1>

    <p><a href="{{ route('tags.index') }}">タグ一覧</a></p>

    {{-- 編集のポップアップの誤りは、ポップアップの中に出す（D-128-03） --}}
    @unless ($termEditFailed)
        @include('partials.flash')
    @endunless

    @if ($record->wordpress_deleted_at)
        <p class="text-error">WordPress側で既に削除されています。</p>
    @endif

    {{-- 詳細（項目名と値の表）。WordPress側で削除済みなら、編集・削除のアイコンは出さない（D-128-01）。DB のアイコンは出す --}}
    <section class="panel">
    @include('partials.panel-title', [
        'title'       => '詳細',
        'dbUrl'       => route('database.blogos-db.show', ['table' => 'tags', 'id' => $record->id]),
        'dbTitle'     => 'タグ詳細',
        'editModal'   => $record->wordpress_deleted_at ? null : 'term-edit-modal',
        'deleteModal' => $record->wordpress_deleted_at ? null : 'term-delete-modal',
    ])
    <table class="data detail-table">
        @foreach ($order as $field)
            @php
                $value = match ($field) {
                    'slug'  => (string) \App\Support\Slug::display($current['slug'] ?? ''),
                    default => (string) ($current[$field] ?? ''),
                };
            @endphp
            <tr>
                <th>{{ $fieldLabels[$field] }}</th>
                <td @if ($field === 'description') style="white-space:pre-wrap;" @endif>@if ($value === '')<span class="text-muted">（なし）</span>@else{{ $value }}@endif
                    @if ($field === 'slug' && $record->link)<br>{{ \App\Support\UrlLink::html($record->link) }}@endif
                </td>
            </tr>
        @endforeach
    </table>
    </section>

    {{-- 関連記事：このタグが付いた投稿（タグ一覧の「記事」の数と同じ。WordPress 側で削除されたものは除く）。一覧パネルと同じ部品（D-160-03） --}}
    @include('partials.list.list-panel', [
        'list'    => $articles,
        'title'   => '関連記事',
        'dbUrl'   => route('database.blogos-db.index', ['table' => 'posts']),
        'dbTitle' => '投稿一覧',
    ])

    @unless ($record->wordpress_deleted_at)
        {{-- 編集のポップアップ（編集のモード。送るボタン「更新」は WordPress を変える。BLOGOS_UI 4-2・4-4）。ironman のパネルの切り抜きに閉じ込められないよう、パネルの外に置く --}}
        <div id="term-edit-modal" class="blog-switch-modal site-modal" data-modal-mode="edit" @if ($termEditFailed) data-modal-autoopen @endif>
            <div class="blog-switch-dialog">
                @include('partials.modal-title', ['title' => 'タグ'])

                @if ($termEditFailed)
                    <ul class="text-error">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                @endif

                <form method="POST" action="{{ route('tags.update', ['id' => $record->id]) }}" id="term-form">
                    @csrf
                    @method('PUT')
                    @include('partials.selected-blog-field')
                    <input type="hidden" name="_form" value="term-edit">
                    @foreach ($fields as $field)
                        <input type="hidden" name="base[{{ $field }}]" value="{{ $current[$field] }}">
                    @endforeach

                    {{-- 名前とスラッグは、左右に半分ずつ（狭い画面では縦。D-104-01） --}}
                    <div class="modal-field-row">
                        <label class="modal-field">
                            <span class="modal-label">名前</span>
                            <input type="text" name="values[name]" value="{{ old('values.name', $current['name']) }}">
                        </label>
                        <label class="modal-field">
                            <span class="modal-label">スラッグ</span>
                            <input type="text" name="values[slug]" value="{{ old('values.slug', \App\Support\Slug::display($current['slug'])) }}">
                        </label>
                    </div>

                    {{-- スラッグを変えると URL が変わる（D-53）。スラッグの入力が今の値から変わったときだけ出す（D-128-02。下の JavaScript） --}}
                    <div class="text-error" id="slug-warning" style="margin-bottom:12px; display:none;">
                        <p style="margin:0 0 4px;"><strong>スラッグを変えると、URL が変わります。</strong></p>
                        <ul style="margin-top:0;">
                            <li>タグのページ：{{ $record->link }}</li>
                            <li>検索エンジンの評価の引き継ぎ・外部のサイトやブックマークからのリンク・Search Console の記録に影響します。記事の中の内部リンクは古い URL のままになります（「内部リンクの確認」で見つかります）。</li>
                        </ul>
                        <p style="margin:0;"><label><input type="checkbox" name="slug_change_confirmed" value="1" id="slug-change-confirmed" @checked(old('slug_change_confirmed'))> URL が変わることを理解したうえで変更します（スラッグを変えるときだけ必要）</label></p>
                    </div>

                    <label class="modal-field">
                        <span class="modal-label">説明</span>
                        <textarea name="values[description]" rows="3">{{ old('values.description', $current['description']) }}</textarea>
                    </label>

                    <p><label><input type="checkbox" name="approved" value="1" @checked($termEditFailed && old('approved'))> 変更した項目をWordPressへ反映することを承認します</label></p>
                    <div class="blog-switch-actions">
                        @include('partials.modal-submit', ['mode' => \App\Support\ModalMode::EDIT, 'submitIcon' => \App\Support\ButtonIcon::WORDPRESS])
                        <button type="button" class="btn-secondary" data-modal-close>キャンセル</button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            // 編集のポップアップの「更新」を押せる条件と、スラッグの警告（D-53・D-128-02）。サーバーでも同じことを確かめる。
            // ・スラッグの警告と確認のチェックは、スラッグの入力が今の値から変わったときだけ出す
            // ・「承認します」が入っていない、またはスラッグの確認のチェックが出ていて入っていないときは、「更新」を押せない
            // ・送るときのブラウザの確認は出さない（ポップアップの上で確かめているため。D-128-02）
            (function () {
                const modal = document.getElementById('term-edit-modal');
                const form = document.getElementById('term-form');
                const submit = form.querySelector('[data-modal-submit]');
                const approved = form.querySelector('[name="approved"]');
                const input = form.querySelector('[name="values[slug]"]');
                const warning = document.getElementById('slug-warning');
                const slugCheck = document.getElementById('slug-change-confirmed');
                const original = @json((string) \App\Support\Slug::display($current['slug'] ?? ''));
                // 大文字と小文字・前後の空白の違いは、変わっていないとみなす（サーバーの Slug::same と同じ）
                const slugChanged = () => modal.dataset.modalMode === 'edit' && input.value.trim().toLowerCase() !== original.toLowerCase();

                const update = () => {
                    const changed = slugChanged();
                    warning.style.display = changed ? '' : 'none';
                    if (! changed) {
                        slugCheck.checked = false;
                    }
                    submit.disabled = ! approved.checked || (changed && ! slugCheck.checked);
                };
                form.addEventListener('input', update);
                form.addEventListener('change', update);
                update();
            })();
        </script>

        {{-- 削除：共通の削除のポップアップ（D-125-01・D-128-04）。表は、名前・スラッグ --}}
        @include('partials.delete-modal', [
            'id'           => 'term-delete-modal',
            'title'        => 'タグ #' . $record->wordpress_id,
            'rows'         => ['名前' => $current['name'], 'スラッグ' => (string) \App\Support\Slug::display($current['slug'])],
            'note'         => 'WordPressから完全に削除します。ゴミ箱はなく、元に戻せません。',
            'notices'      => ['関連している投稿：' . $linkedPostCount . '件'],
            'action'       => route('tags.destroy', ['id' => $record->id]),
            'confirmValue' => $record->wordpress_id,
            'hidden'       => ['_method' => 'DELETE'],
        ])
    @endunless

@endsection
