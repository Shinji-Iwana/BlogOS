{{--
    画面で集めた行の表（D-177-01。docs/BLOGOS_UI.md 3-8）。共通の一覧パネル（partials/list/list-panel）と同じ見た目で、パネルの中に置く。
    上から「全○件」→ 表（高さは「見出し1行＋折り返しのない1行×15行」に固定し、超える分は表の中でスクロールし、見出しは上に残す。D-192-01）→「全○件を表示」（ページが複数なら「全○件中 a〜b件を表示」）とページ送り。
    見出しを押すと、昇順（↑）→ 降順（↓）→ 解除。決まった並びの項目は、最初から見出しに ↑・↓ を出し、押すと昇順 ↔ 降順（App\Support\SortableList）。
    表示項目の設定（歯車）と DB のアイコンは置かない（1つの DB のテーブルの一覧ではないため。アクティビティログと同じ。D-166-03）。
    受け取る値：$list（App\Support\SortableList）、$columns（[['heading' => 見出し, 'key' => 並べ替えの項目（任意。なければ押せない見出し）, 'class' => 見出しの class（任意。例：list-col-toggle・list-col-actions。D-219-02）], …]）、
    $row（1行の <td> を出す部品の名前。$row に行を渡す）、$rowWith（任意。行の部品にほかに渡す値）、$empty（任意。0件のときの文。省略時は「ありません。」）
--}}
@php
    $sortableRows = $list->rows();
    [$sortableKey, $sortableDir] = $list->sort();
@endphp
<a id="{{ $list->name() }}"></a>
@include('partials.list.count', ['total' => $sortableRows->total()])
<div class="list-table-scroll" data-list-scroll>
    <table class="data list-table" style="width:100%;">
        <thead>
            <tr>
                @foreach ($columns as $column)
                    @if (isset($column['key']) && $list->sortable($column['key']))
                        <th class="list-sortable{{ isset($column['class']) ? ' ' . $column['class'] : '' }}"><a href="{{ $list->sortUrl($column['key']) }}" title="押すと並べ替え（昇順 → 降順 → 解除）">{{ $column['heading'] }}@if ($sortableKey === $column['key'])<span class="list-sort-icon" aria-label="{{ $sortableDir === 'asc' ? '昇順' : '降順' }}">{{ $sortableDir === 'asc' ? '↑' : '↓' }}</span>@endif</a></th>
                    @else
                        <th{!! isset($column['class']) ? ' class="' . e($column['class']) . '"' : '' !!}>{{ $column['heading'] }}</th>
                    @endif
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($sortableRows as $sortableRow)
                <tr>@include($row, ['row' => $sortableRow] + ($rowWith ?? []))</tr>
            @empty
                <tr><td colspan="{{ count($columns) }}">{{ $empty ?? 'ありません。' }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $sortableRows->links('partials.list.pager') }}
{{-- 15行分（折り返しのない1行×15行）を超える分を表の中でスクロールする動き（共通の一覧パネルと同じ。list-settings.js） --}}
@once
    <script src="{{ asset('js/list-settings.js') }}?v={{ @filemtime(public_path('js/list-settings.js')) }}" defer></script>
@endonce
