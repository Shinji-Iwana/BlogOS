{{--
    一覧の条件パネル（表示項目の設定をする一覧で共通。D-153-06。docs/BLOGOS_UI.md 3-9）。
    表示項目のポップアップで「検索可」にした項目だけを、表示項目の順に出す。1つもなければ、パネルごと出さない（M）。
    項目は「上にラベル、下に値」（ポップアップの項目と同じ形。D-99・D-109）。パソコンは4つに分けて並べ、文字・日時の範囲は2つ分、数の範囲・選ぶ欄は1つ分を使う。
    入りきらない項目は次の行へ（S）。スマホは1列。「検索」は右端（GET で送る。並べ替えは残し、ページは1ページ目に戻す）。
    欄の形：文字は「含む」、数・日時は範囲、決まった値は選ぶ欄（複数選べる）、1対1のテーブルの名前の項目は、押せない入力欄と虫眼鏡のボタン（選択のポップアップ。U・X）。
    選んだ値は「 / 」でつなぐ（D-132-02）。決まった値の選択肢は「名前 値」の形で、値（英語の名前）は括弧を付けず薄い色で出す（D-220-03）。動きは public/js/list-settings.js。
    受け取る値：$list（App\Support\ListSettings\ListTable）、$title（任意。パネルの題名。省略時は「条件」）
--}}
@php
    $listFields = $list->filterFields();
    $listDom = $list->domId();
    $listFilterName = $list->param('f');
@endphp
@if ($listFields !== [])
    <section class="panel list-filter-panel" id="{{ $listDom }}-filter">
        @include('partials.panel-title', ['title' => $title ?? '条件'])
        <form method="GET" action="{{ url()->current() }}" data-list-filter="{{ $listDom }}">
            @foreach ($list->keptQuery() as $keptName => $keptValue)
                <input type="hidden" name="{{ $keptName }}" value="{{ $keptValue }}">
            @endforeach
            {{-- 検索した印（何も選ばなくても、最初の条件に戻さない）と、条件パネルにない項目の条件（引き継いだ条件など。検索しても残す。D-153-16） --}}
            <input type="hidden" name="{{ $list->param('searched') }}" value="1">
            @foreach ($list->hiddenFilters() as $hiddenName => $hiddenValue)
                <input type="hidden" name="{{ $hiddenName }}" value="{{ $hiddenValue }}">
            @endforeach
            <div class="list-filter-grid">
                @foreach ($listFields as $field)
                    @php
                        $fieldItem = $field['item'];
                        $fieldName = $listFilterName . '[' . $fieldItem->key . ']';
                        $fieldValue = $field['value'] ?? [];
                        $fieldSelected = $fieldValue['values'] ?? [];
                    @endphp
                    <div class="list-filter-field{{ $field['wide'] ? ' is-wide' : '' }}">
                        @if ($fieldItem->filter === 'text')
                            <label>
                                <span class="list-filter-label">{{ $field['heading'] }}</span>
                                <input type="text" name="{{ $fieldName }}" value="{{ $fieldValue['text'] ?? '' }}" placeholder="含む">
                            </label>
                        @elseif ($fieldItem->filter === 'range')
                            @php $rangeType = in_array($fieldItem->type, ['date', 'datetime'], true) ? 'date' : 'number'; @endphp
                            <span class="list-filter-label">{{ $field['heading'] }}</span>
                            <div class="list-range">
                                <input type="{{ $rangeType }}" @if ($rangeType === 'number') step="any" @endif name="{{ $fieldName }}[from]" value="{{ $fieldValue['from'] ?? '' }}" aria-label="{{ $field['heading'] }}（から）">
                                <span>〜</span>
                                <input type="{{ $rangeType }}" @if ($rangeType === 'number') step="any" @endif name="{{ $fieldName }}[to]" value="{{ $fieldValue['to'] ?? '' }}" aria-label="{{ $field['heading'] }}（まで）">
                            </div>
                        @elseif ($fieldItem->filter === 'choice')
                            <span class="list-filter-label">{{ $field['heading'] }}</span>
                            {{-- 複数選べる選ぶ欄（見た目は選ぶ欄と同じ。押すと、チェックの一覧が開く） --}}
                            <details class="list-multi" data-list-multi>
                                <summary><span class="list-multi-text"></span></summary>
                                <div class="list-multi-list">
                                    @foreach ($field['options'] as [$optionValue, $optionText, $optionSub])
                                        <label><input type="checkbox" name="{{ $fieldName }}[]" value="{{ $optionValue }}" @checked(in_array($optionValue, $fieldSelected, true))>{{ $optionText }}@if ($optionSub !== null) <span class="text-muted">{{ $optionSub }}</span>@endif</label>
                                    @endforeach
                                </div>
                            </details>
                        @elseif ($fieldItem->filter === 'pick')
                            @php $optionNames = collect($field['options'])->mapWithKeys(fn ($option) => [$option[0] => $option[1]]); @endphp
                            <span class="list-filter-label">{{ $field['heading'] }}</span>
                            <div class="list-pick" data-list-pick="{{ $fieldName }}" data-pick-modal="{{ $listDom }}-pick" data-pick-title="{{ $field['heading'] }}">
                                <span data-pick-values>
                                    @foreach ($fieldSelected as $pickedValue)
                                        <input type="hidden" name="{{ $fieldName }}[]" value="{{ $pickedValue }}">
                                    @endforeach
                                </span>
                                @php $pickedText = collect($fieldSelected)->map(fn ($value) => $optionNames[$value] ?? $value)->implode(\App\Support\ListSettings\ListTable::SEPARATOR); @endphp
                                <input type="text" disabled value="{{ $pickedText }}" title="{{ $pickedText }}" placeholder="（指定なし）" aria-label="{{ $field['heading'] }}" data-pick-view>
                                <button type="button" class="btn-secondary panel-icon-button" data-pick-open title="{{ $field['heading'] }}を選ぶ" aria-label="{{ $field['heading'] }}を選ぶ"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><span aria-hidden="true">&#8203;</span></button>
                                <script type="application/json" data-pick-options>@json($field['options'])</script>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
            <div class="list-filter-actions"><button type="submit" class="btn-secondary">検索</button></div>
        </form>
    </section>
    @include('partials.list.pick-modal', ['list' => $list])
@endif
