{{--
    タグのポップアップ（新規のモード。送るボタン「登録」は WordPress を変える。BLOGOS_UI 4-2・4-4）。項目と並びは、タグの編集のポップアップと同じ（D-161-01）。
    タグ一覧の「一覧」パネルの新規（＋）のアイコンから開く。カテゴリのポップアップ（categories/partials/create-modal）と同じ形で、親カテゴリの欄はない。
    ironman のパネルの切り抜きに閉じ込められないよう、パネルの外に置く。
    入力の誤り・作れなかったときは、ポップアップを開いたままにして中に誤りを出す（D-128-03 と同じ。入れた値は残す）。
--}}
@php $tagCreateFailed = old('_form') === 'tag-create' && $errors->any(); @endphp
<div id="tag-create-modal" class="blog-switch-modal site-modal" data-modal-mode="create" @if ($tagCreateFailed) data-modal-autoopen @endif>
    <div class="blog-switch-dialog">
        @include('partials.modal-title', ['title' => 'タグ'])

        @if ($tagCreateFailed)
            <ul class="text-error">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif

        <form method="POST" action="{{ route('tags.store') }}" id="tag-create-form">
            @csrf
            @include('partials.selected-blog-field')
            <input type="hidden" name="_form" value="tag-create">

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

            <p><label><input type="checkbox" name="approved" value="1" @checked($tagCreateFailed && old('approved'))> このタグをWordPressに作ることを承認します</label></p>
            <div class="blog-switch-actions">
                @include('partials.modal-submit', ['mode' => \App\Support\ModalMode::CREATE, 'submitIcon' => \App\Support\ButtonIcon::WORDPRESS])
                <button type="button" class="btn-secondary" data-modal-close>キャンセル</button>
            </div>
        </form>
    </div>
</div>

<script>
    (function () {
        const form = document.getElementById('tag-create-form');
        const submit = form.querySelector('[data-modal-submit]');
        const approved = form.querySelector('[name="approved"]');
        // 「登録」は、「承認します」が入るまで押せない（編集のポップアップと同じ。サーバーでも確かめる）
        const update = () => { submit.disabled = ! approved.checked; };
        approved.addEventListener('change', update);
        update();
    })();
</script>
