{{--
    カテゴリのポップアップ（新規のモード。送るボタン「登録」は WordPress を変える。BLOGOS_UI 4-2・4-4）。項目と並びは、カテゴリの編集のポップアップと同じ。
    カテゴリ一覧の「一覧」パネルの新規（＋）のアイコン（D-141-02）と、子カテゴリ案の「登録」のボタン（D-152-01）から開く。
    ironman のパネルの切り抜きに閉じ込められないよう、パネルの外に置く。

    子カテゴリ案から開くときは、開く要素の data-category-prefill（JSON）の値を入れて開く（D-152-01・D-152-02）：
      parent（親カテゴリの WordPress の ID）・name・slug・description（案の範囲）・suggestion（案の ID。登録すると、その案を「採用」にする）
    入力の誤り・作れなかったときは、ポップアップを開いたままにして中に誤りを出す（D-128-03 と同じ。入れた値と案の ID は残す）。

    受け取る値：$parents（親カテゴリの選択肢。一覧と同じ親子の順。D-141-01）
--}}
@php $categoryCreateFailed = old('_form') === 'category-create' && $errors->any(); @endphp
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
            {{-- 子カテゴリ案から開いたときの、案の ID（＋から開いたときは空） --}}
            <input type="hidden" name="suggestion_id" value="{{ $categoryCreateFailed ? old('suggestion_id') : '' }}">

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
    (function () {
        const form = document.getElementById('category-create-form');
        const submit = form.querySelector('[data-modal-submit]');
        const approved = form.querySelector('[name="approved"]');
        // 「登録」は、「承認します」が入るまで押せない（編集のポップアップと同じ。サーバーでも確かめる）
        const update = () => { submit.disabled = ! approved.checked; };
        approved.addEventListener('change', update);
        update();

        // 子カテゴリ案の「登録」から開くときは、案の親カテゴリ・名前・スラッグ・範囲（説明）を入れる（D-152-01・D-152-02）。
        // 開くこと自体は、共通の data-modal-open が行う。承認のチェックは、毎回外した状態にする
        const field = (name) => form.querySelector('[name="' + name + '"]');
        document.querySelectorAll('[data-category-prefill]').forEach(function (opener) {
            opener.addEventListener('click', function () {
                const prefill = JSON.parse(opener.dataset.categoryPrefill);
                field('values[parent]').value = String(prefill.parent ?? 0);
                field('values[name]').value = prefill.name ?? '';
                field('values[slug]').value = prefill.slug ?? '';
                field('values[description]').value = prefill.description ?? '';
                field('suggestion_id').value = prefill.suggestion ?? '';
                approved.checked = false;
                update();
            });
        });
    })();
</script>
