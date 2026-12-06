{{--
    記事の企画の「企画」のポップアップ（partials/ai-modal）の、画面ごとの項目（D-156-02。子カテゴリの企画の categories/suggestions/partials/planning-fields と同じ形）。
    単位は、いつも「子カテゴリの、まだ記事にしていない内容」（unit=articles。D-155-03）。
    カテゴリは、子カテゴリを親カテゴリの名前ごとにまとめる。子カテゴリのないカテゴリは、そのまま選べる。
    受け取る値：$categories（カテゴリ）、$counts（カテゴリの ID => 公開中の記事の数）、$selected（最初に選ぶカテゴリの ID）、$kinds（記事種類の指定の選択肢）、$aiFailed（誤りで戻ったか）
--}}
@php
    $selectedCategory = $aiFailed ? (int) old('category_id') : $selected;
@endphp
<input type="hidden" name="unit" value="articles">
<label class="modal-field">
    <span class="modal-label">カテゴリ</span>
    <select name="category_id">
        @foreach ($categories->whereNull('parent_id') as $parent)
            @php $children = $categories->where('parent_id', $parent->id); @endphp
            @if ($children->isEmpty())
                <option value="{{ $parent->id }}" @selected($selectedCategory === $parent->id)>{{ $parent->name }}（{{ $counts[$parent->id] ?? 0 }}記事）</option>
            @else
                <optgroup label="{{ $parent->name }}">
                    @foreach ($children as $child)
                        <option value="{{ $child->id }}" @selected($selectedCategory === $child->id)>{{ $child->name }}（{{ $counts[$child->id] ?? 0 }}記事）</option>
                    @endforeach
                </optgroup>
            @endif
        @endforeach
    </select>
</label>
<p class="text-muted">選んだカテゴリの、まだ記事にしていない内容の案を出します（子カテゴリを選びます。子カテゴリのないカテゴリは、そのまま選べます）。</p>
{{-- 記事種類の指定（少ない種類を狙う・収益記事を企画する。D-83-04） --}}
<label class="modal-field">
    <span class="modal-label">記事種類の指定 @include('partials.tip', ['tip' => "指定すると、その記事種類の案だけを出します。画面の「カテゴリごとの記事種類」で少ない種類を選ぶと、偏りを減らせます。\n収益記事は、登録済みの教材（提携中のリンクがあり、情報を調べたもの）から比べる教材を選び、収益記事へのリンクを置く集客記事も案に含めます。ブログ全体で、1つのテーマにつき1記事にします。"])</span>
    <select name="article_kind">
        <option value="">指定なし（AI が選ぶ）</option>
        @foreach ($kinds as $value => $label)
            <option value="{{ $value }}" @selected($aiFailed && old('article_kind') === $value)>{{ $label }}</option>
        @endforeach
    </select>
</label>
<label class="modal-field">
    <span class="modal-label">補足（重点を置きたい内容・対象の読者など）</span>
    <textarea name="notes" rows="3">{{ $aiFailed ? old('notes') : '' }}</textarea>
</label>
