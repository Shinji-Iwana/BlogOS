{{--
    教材の「企画」のポップアップ（partials/ai-modal）の、画面ごとの項目（D-172-01。以前の画面「AIで新しい教材の候補を探す」の項目）。
    受け取る値：$categories（カテゴリ。posts_count 付き）、$selected（最初に選ぶカテゴリの ID。0 なら未選択）、$aiFailed（誤りで戻ったか）
--}}
@php
    $selectedCategory = $aiFailed ? (int) old('category_id') : $selected;
@endphp
<label class="modal-field">
    <span class="modal-label">カテゴリ</span>
    <select name="category_id" required>
        <option value="">（選んでください）</option>
        @foreach ($categories as $category)
            <option value="{{ $category->id }}" @selected($selectedCategory === $category->id)>{{ $category->name }}（{{ $category->posts_count }}記事）</option>
        @endforeach
    </select>
</label>
{{-- 説明は短く（記事の企画と同じ形）。詳しい説明は、題名の右の「?」（materials/partials/discovery-modal） --}}
<p class="text-muted">選んだカテゴリの読者に紹介できそうな、新しい教材の候補を探します（登録済みの教材は除きます）。</p>
<div class="modal-field-row">
    <label class="modal-field">
        <span class="modal-label">教材の種類</span>
        <select name="kind">
            <option value="">全て</option>
            @foreach (\App\Enums\MaterialKind::cases() as $option)
                <option value="{{ $option->value }}" @selected($aiFailed && old('kind') === $option->value)>{{ $option->label() }}</option>
            @endforeach
        </select>
    </label>
    <label class="modal-field">
        <span class="modal-label">探す数</span>
        <input type="number" name="count" value="{{ $aiFailed ? old('count', 5) : 5 }}" min="1" max="10">
    </label>
</div>
<label class="modal-field">
    <span class="modal-label">書籍を探す語句（任意） @include('partials.tip', ['tip' => "楽天ブックスAPIで書名を探す語句です。空なら、カテゴリ名で探します。\nカテゴリ名が「Event（イベント操作）」のような場合は、「JavaScript イベント」などと入れてください。"])</span>
    <input type="text" name="words" value="{{ $aiFailed ? old('words') : '' }}" placeholder="例：JavaScript">
</label>
<label class="modal-field">
    <span class="modal-label">補足（探したい教材の条件など。任意）</span>
    <textarea name="notes" rows="3" placeholder="例：初心者向けを中心に。資格の対策本も含める">{{ $aiFailed ? old('notes') : '' }}</textarea>
</label>
