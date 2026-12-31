{{--
    画像のポップアップ（新規のモード。題名「画像」、送るボタン「登録」は BlogOS を変える。BLOGOS_UI 4-2・4-4。D-174-01）。
    画面「画像」の一覧パネルのアップロードのアイコンから開く。以前は画像の画面の「画像をアップロードする」の枠だった（項目と送り先 images.store は同じ）。
    ironman のパネルの切り抜きに閉じ込められないよう、パネルの外に置く。
    入力の誤り・登録できなかったときは、ポップアップを開いたままにして中に誤りを出す（D-128-03 と同じ。ファイル以外の入れた値は残す）。
    送る前に、横幅が上限を超える画像をブラウザで縮める（images/partials/resize-script。data-resize）。
--}}
@php $uploadFailed = old('_form') === 'image-upload' && $errors->any(); @endphp
<div id="image-upload-modal" class="blog-switch-modal site-modal" data-modal-mode="create" @if ($uploadFailed) data-modal-autoopen @endif>
    <div class="blog-switch-dialog">
        @include('partials.modal-title', ['title' => '画像', 'tip' => "スクリーンショット・実行結果など、実際の画面を撮った画像を登録します。\n登録した後、画像の詳細で alt（画像の代わりの文章）とファイル名を入れて、確認済みにしてください。"])

        @if ($uploadFailed)
            <ul class="text-error">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif

        <form method="POST" action="{{ route('images.store') }}" enctype="multipart/form-data">
            @csrf
            @include('partials.selected-blog-field')
            <input type="hidden" name="_form" value="image-upload">

            <div class="modal-field">
                <span class="modal-label">種類</span>
                <div>
                    @foreach (\App\Enums\ImageKind::cases() as $option)
                        <label style="margin-right:12px; white-space:nowrap;"><input type="radio" name="kind" value="{{ $option->value }}" @checked(($uploadFailed ? old('kind') : 'screenshot') === $option->value)> {{ $option->label() }}</label>
                    @endforeach
                </div>
            </div>
            <label class="modal-field">
                <span class="modal-label">画像の名前</span>
                <input type="text" name="title" value="{{ $uploadFailed ? old('title') : '' }}" required placeholder="例：Chrome の開発者ツールのコンソール">
            </label>
            <label class="modal-field">
                <span class="modal-label">説明（任意）</span>
                <textarea name="description" rows="2">{{ $uploadFailed ? old('description') : '' }}</textarea>
            </label>
            <div class="modal-field">
                <span class="modal-label">ファイル</span>
                <input type="file" name="file" accept="image/png,image/jpeg,image/webp" data-resize="upload-note" required>
                <div id="upload-note" class="text-muted"></div>
                <div class="text-muted">PNG・JPEG・WebP（{{ number_format(config('blogos.ai.image.max_upload_kb') / 1024) }}<span class="num-unit">MB</span> まで）。横幅が{{ config('blogos.ai.image.max_width') }}px を超える画像は、送る前に縮めます。</div>
            </div>

            <div class="blog-switch-actions">
                @include('partials.modal-submit', ['mode' => \App\Support\ModalMode::CREATE, 'submitIcon' => \App\Support\ButtonIcon::BLOGOS])
                <button type="button" class="btn-secondary" data-modal-close>キャンセル</button>
            </div>
        </form>
    </div>
</div>
