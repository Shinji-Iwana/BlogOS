{{--
    カテゴリの詳細と、情報の更新・削除（WordPressへ反映する。WORDPRESS_API 21-3・22章）。URL は /categories/{id}（D-143-01。以前はタグ・メディアと同じ terms/edit の画面）

    「詳細」パネル（項目名と値の表）の題名の行の右端に、DB（円柱）・編集（鉛筆）・削除（ごみ箱）のアイコンを置く（D-128-01・D-143-02。BLOGOS_UI 2-5）。
    ・DB：BlogOS の DB のカテゴリ（categories）の詳細を開く（以前の画面の上のリンク「DBの値と変更履歴」の代わり。D-143-02）。ツールチップは「DB（カテゴリ詳細）」（D-144-01）
    ・編集：編集のポップアップ。画面を開いた時点の値を base として送り、反映の直前にWordPressの最新の値と比べて競合を確認する。
      スラッグを変えると URL が変わるため、スラッグの入力が今の値から変わったときだけ、警告と確認のチェックを出す（D-53・D-128-02）。
      「承認します」が入っていないとき、またはスラッグの確認のチェックが出ていて入っていないときは、「更新」を押せない（サーバーでも確かめる）。
      入力の誤りや反映できなかったときは、ポップアップを開いたままにして誤りを出す（ブログの登録と同じ形。_form。D-128-03）。
      送り先は PUT /categories/{id}（categories.update。D-144-02）
    ・削除：共通の削除のポップアップ（partials/delete-modal。D-125-01）。確認のため WordPress ID を入力させる（D-128-04）。送り先は DELETE /categories/{id}（categories.destroy。D-144-02）

    「詳細」パネルの下の「関連記事」パネルに、このカテゴリが付いた投稿の一覧（タイトル・ステータス・記事種類）を出す（D-145-02）。
--}}

@extends('layouts.app')

@section('content')

    @php
        $label = \App\Services\Push\TermPushService::label($record);
        $fieldLabels = ['name' => '名前', 'slug' => 'スラッグ', 'description' => '説明', 'parent' => '親カテゴリ'];
        // 並び：親カテゴリを先頭に（確認画面 mock-term-modal）
        $order = ['parent', 'name', 'slug', 'description'];
        $termEditFailed = old('_form') === 'term-edit' && $errors->any();
    @endphp

    <h1>カテゴリ：{{ $label }}</h1>

    <p><a href="{{ route('categories.index') }}">カテゴリ一覧へ</a></p>

    {{-- 編集のポップアップの誤りは、ポップアップの中に出す（D-128-03） --}}
    @unless ($termEditFailed)
        @include('partials.flash')
    @endunless

    @if ($record->wordpress_deleted_at)
        <p class="text-error">WordPress側で既に削除されています。</p>
    @endif

    {{-- 詳細（項目名と値の表）。WordPress側で削除済みなら、編集・削除のアイコンは出さない（D-128-01）。DB のアイコンは出す（D-143-02） --}}
    <section class="panel">
    @include('partials.panel-title', [
        'title'       => '詳細',
        'dbUrl'       => route('database.blogos-db.show', ['table' => 'categories', 'id' => $record->id]),
        'dbTitle'     => 'カテゴリ詳細',
        'editModal'   => $record->wordpress_deleted_at ? null : 'term-edit-modal',
        'deleteModal' => $record->wordpress_deleted_at ? null : 'term-delete-modal',
    ])
    <table class="data detail-table">
        @foreach ($order as $field)
            @php
                $value = match ($field) {
                    'parent' => $record->parent?->pathName() ?? '',
                    'slug'   => (string) \App\Support\Slug::display($current['slug'] ?? ''),
                    default  => (string) ($current[$field] ?? ''),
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

    {{-- 関連記事：このカテゴリが付いた投稿（カテゴリ一覧の「記事」の数と同じ。WordPress 側で削除されたものは除く。D-145-02）。
         一覧の共通ルール（ページ送り・表示件数の行。BLOGOS_UI 3-1・3-2・3-8）。タイトルは投稿一覧と同じく記事の詳細へ。ステータス・記事種類は日本語 --}}
    @php
        $statusLabels = \App\Support\ValueLabels::parse(\App\Support\DatabaseColumns::describe('posts', 'status'));
        $typeLabels = \App\Support\ValueLabels::parse(\App\Support\DatabaseColumns::describe('article_managements', 'article_type'));
    @endphp
    <section class="panel">
    @include('partials.panel-title', ['title' => '関連記事'])
    @include('partials.history-count', ['paginator' => $posts, 'order' => '公開日の新しい順'])
    <div style="overflow-x:auto;">
        <table class="data">
            <thead>
                <tr>
                    <th>タイトル</th>
                    {{-- ステータス・記事種類は折り返さない（D-148-01） --}}
                    <th class="cell-nowrap">ステータス</th>
                    <th class="cell-nowrap">記事種類</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($posts as $post)
                    <tr>
                        <td><a href="{{ route('articles.show', ['type' => 'posts', 'id' => $post->id]) }}">{{ $post->title_raw ?: '（タイトルなし）' }}</a></td>
                        <td class="cell-nowrap">{{ $statusLabels[$post->status] ?? $post->status }}</td>
                        <td class="cell-nowrap">@if (filled($post->article_type)){{ $typeLabels[$post->article_type] ?? $post->article_type }}@else<span class="text-muted">（未設定）</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="3">このカテゴリの記事はありません。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $posts->links() }}
    </section>

    @unless ($record->wordpress_deleted_at)
        {{-- 編集のポップアップ（編集のモード。送るボタン「更新」は WordPress を変える。BLOGOS_UI 4-2・4-4）。ironman のパネルの切り抜きに閉じ込められないよう、パネルの外に置く --}}
        <div id="term-edit-modal" class="blog-switch-modal site-modal" data-modal-mode="edit" @if ($termEditFailed) data-modal-autoopen @endif>
            <div class="blog-switch-dialog">
                @include('partials.modal-title', ['title' => 'カテゴリ'])

                @if ($termEditFailed)
                    <ul class="text-error">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                @endif

                <form method="POST" action="{{ route('categories.update', ['id' => $record->id]) }}" id="term-form">
                    @csrf
                    @method('PUT')
                    @include('partials.selected-blog-field')
                    <input type="hidden" name="_form" value="term-edit">
                    @foreach ($fields as $field)
                        <input type="hidden" name="base[{{ $field }}]" value="{{ $current[$field] }}">
                    @endforeach

                    <label class="modal-field">
                        <span class="modal-label">親カテゴリ</span>
                        {{-- 選択肢は、カテゴリの一覧と同じ親子の順（D-141-01） --}}
                        <select name="values[parent]">
                            @include('categories.partials.parent-options', ['parents' => $parents, 'selected' => old('values.parent', $current['parent'])])
                        </select>
                    </label>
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
                            <li>カテゴリのページ：{{ $record->link }}</li>
                            <li>このカテゴリと子カテゴリの記事 <strong>{{ $slugImpact['count'] }}件</strong> の URL（記事の URL にカテゴリのスラッグが入るため）
                                @if ($slugImpact['example'])
                                    <br>例：{{ $slugImpact['example']->link }}
                                    <br>　→ <span id="slug-example-after" data-template="{{ $slugImpact['example']->link }}">（スラッグを変えると、ここに変わった後の URL を出します）</span>
                                @endif
                            </li>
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
                const after = document.getElementById('slug-example-after');
                const original = @json((string) \App\Support\Slug::display($current['slug'] ?? ''));
                const escape = (text) => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                // 大文字と小文字・前後の空白の違いは、変わっていないとみなす（サーバーの Slug::same と同じ）
                const slugChanged = () => modal.dataset.modalMode === 'edit' && input.value.trim().toLowerCase() !== original.toLowerCase();

                const update = () => {
                    const changed = slugChanged();
                    warning.style.display = changed ? '' : 'none';
                    if (! changed) {
                        slugCheck.checked = false;
                    }
                    if (after && changed) {
                        // 例の URL の中の、このカテゴリのスラッグの部分（読める形・符号化した形のどちらでも）を置き換える
                        const pattern = new RegExp('/(' + escape(original) + '|' + escape(encodeURIComponent(original)) + ')/', 'i');
                        after.textContent = after.dataset.template.replace(pattern, '/' + encodeURIComponent(input.value.trim()) + '/');
                    } else if (after) {
                        after.textContent = '（スラッグを変えると、ここに変わった後の URL を出します）';
                    }
                    submit.disabled = ! approved.checked || (changed && ! slugCheck.checked);
                };
                form.addEventListener('input', update);
                form.addEventListener('change', update);
                update();
            })();
        </script>

        {{-- 削除：共通の削除のポップアップ（D-125-01・D-128-04）。表は、親カテゴリ・名前・スラッグ --}}
        @include('partials.delete-modal', [
            'id'           => 'term-delete-modal',
            'title'        => 'カテゴリ #' . $record->wordpress_id,
            'rows'         => ['親カテゴリ' => $record->parent?->pathName() ?? '', '名前' => $current['name'], 'スラッグ' => (string) \App\Support\Slug::display($current['slug'])],
            'note'         => 'WordPressから完全に削除します。ゴミ箱はなく、元に戻せません。',
            'notices'      => ['関連している投稿：' . $linkedPostCount . '件（WordPressは、関連していた投稿のカテゴリを付け替えます）'],
            'action'       => route('categories.destroy', ['id' => $record->id]),
            'confirmValue' => $record->wordpress_id,
            'hidden'       => ['_method' => 'DELETE'],
        ])
    @endunless

@endsection
