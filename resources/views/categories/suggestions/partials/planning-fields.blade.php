{{--
    子カテゴリ案の「企画」のポップアップ（partials/ai-modal）の、画面ごとの項目（D-150-02）。
    記事の企画（topics.store）の単位「親カテゴリの、足りない子カテゴリ」で送る（unit=categories。記事種類の指定は使わない）。
    受け取る値：$planningParents（親カテゴリ。カテゴリ一覧と同じ順。children_count：子カテゴリの数）、$aiFailed（誤りで戻ったか）
--}}
<input type="hidden" name="unit" value="categories">
<label class="modal-field">
    <span class="modal-label">親カテゴリ</span>
    <select name="category_id">
        @foreach ($planningParents as $parent)
            <option value="{{ $parent->id }}" @selected($aiFailed && (int) old('category_id') === $parent->id)>{{ $parent->name }}（子カテゴリ {{ $parent->children_count }}個）</option>
        @endforeach
    </select>
</label>
<p class="text-muted">選んだ親カテゴリの下に、足りない子カテゴリ（名前・スラッグ・範囲・ロードマップの中の位置）の案を出します。</p>
<label class="modal-field">
    <span class="modal-label">補足（重点を置きたい内容・対象の読者など）</span>
    <textarea name="notes" rows="3">{{ $aiFailed ? old('notes') : '' }}</textarea>
</label>
