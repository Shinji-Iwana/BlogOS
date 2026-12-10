{{--
    画像の「企画」のポップアップ（partials/ai-modal）の、画面ごとの項目（D-175-01。以前は画面「画像」の「AI で図を作る」の枠の項目）。
    受け取る値：$formats（形式。App\Services\Ai\Prompts\ImagePromptValues::FORMATS）、$target（最初に入れる図を載せる記事。posts:ID）、$aiFailed（誤りで戻ったか）
--}}
<label class="modal-field">
    <span class="modal-label">図の名前</span>
    <input type="text" name="title" value="{{ $aiFailed ? old('title') : '' }}" required placeholder="例：addEventListener の処理の流れ">
</label>
<label class="modal-field">
    <span class="modal-label">どんな図か</span>
    <textarea name="description" rows="4" required placeholder="例：ボタンをクリックしてから、イベントが発生し、登録した関数が呼ばれるまでの流れ">{{ $aiFailed ? old('description') : '' }}</textarea>
</label>
{{-- 形式と図を載せる記事は、左右に半分ずつ（狭い画面では縦。D-104-01） --}}
<div class="modal-field-row">
    <label class="modal-field">
        <span class="modal-label">形式 @include('partials.tip', ['tip' => "AIが選ぶ：手順・構造は SVG の図、例え話・概念のイメージはイラストを AI が選びます。\nSVG の図は画面で確かめて PNG にします。イラストは画像モデルで作ります（もう一方の形式でも作って比べられます）。"])</span>
        <select name="format">
            @foreach ($formats as $value => $label)
                <option value="{{ $value }}" @selected(($aiFailed ? old('format', 'auto') : 'auto') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label class="modal-field">
        <span class="modal-label">図を載せる記事（任意） @include('partials.tip', ['tip' => '図を載せる記事を「posts:ID」（投稿）・「pages:ID」（固定ページ）・「drafts:ID」（編集案）の形で入れると、その記事を AI に渡します（例：posts:123）。'])</span>
        <input type="text" name="target" value="{{ $aiFailed ? old('target') : $target }}" placeholder="posts:123">
    </label>
</div>
<label class="modal-field">
    <span class="modal-label">補足（任意）</span>
    <textarea name="notes" rows="2">{{ $aiFailed ? old('notes') : '' }}</textarea>
</label>
