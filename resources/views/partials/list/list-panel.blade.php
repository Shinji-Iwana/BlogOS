{{--
    一覧のパネル（表示項目の設定をする一覧で共通。D-153。docs/BLOGOS_UI.md 3-8・3-9）。
    題名の行の右端に、モード（新規など）→ DB → 設定（歯車。表示項目のポップアップ）のアイコン（D-153-01）。
    上から：「検索条件」（いつもの条件と、検索した項目と値の2列の表。解除はなし。T）→「全○件」→ 表 → 「全○件を表示」（ページが複数なら「全○件中 a〜b件を表示」）とページ送り（同じ行の右端）。
    表は、表示項目の順に列を並べる（左端は ID。詳細を開くリンク）。20行を超える分は、表の中でスクロールし、見出しは上に残す（1ページは50件のまま。V）。
    見出しを押すと、昇順（↑）→ 降順（↓）→ 解除（覚えない。O）。行ごとの操作の列は、表示項目の外で、いつも右端（③）。
    受け取る値：$list（App\Support\ListSettings\ListTable）、$title（任意。省略時は「一覧」）、
    $createModal・$dbUrl・$dbTitle・$aiModal・$aiTitle（任意。partials/panel-title と同じ）、
    $rowActions（任意。['heading' => 見出し, 'view' => 行ごとの部品（$row を渡す）, 'with' => ほかに渡す値]）
--}}
@php
    $listRows = $list->rows();
    $listColumns = $list->columns();
    $listDom = $list->domId();
    $listConditions = $list->conditions();
    $listSort = $list->sort();
@endphp
<section class="panel list-panel" id="{{ $listDom }}-panel">
    @include('partials.panel-title', [
        'title'         => $title ?? '一覧',
        'createModal'   => $createModal ?? null,
        'dbUrl'         => $dbUrl ?? null,
        'dbTitle'       => $dbTitle ?? null,
        'aiModal'       => $aiModal ?? null,
        'aiTitle'       => $aiTitle ?? null,
        'settingsModal' => $listDom . '-settings',
    ])
    @if ($listConditions !== [])
        <p class="list-conditions-title">検索条件</p>
        <table class="data detail-table list-conditions">
            @foreach ($listConditions as $conditionName => $conditionValue)
                <tr><th>{{ $conditionName }}</th><td>{{ $conditionValue }}</td></tr>
            @endforeach
        </table>
    @endif
    <p class="list-count">全{{ number_format($listRows->total()) }}件</p>
    <div class="list-table-scroll" data-list-scroll>
        <table class="data list-table" style="width:100%;">
            <thead>
                <tr>
                    @foreach ($listColumns as $column)
                        @php $columnItem = $column['item']; @endphp
                        @if ($columnItem->sortable())
                            <th class="list-sortable"><a href="{{ $list->sortUrl($columnItem) }}" title="押すと並べ替え（昇順 → 降順 → 解除）">{{ $column['heading'] }}@if ($listSort !== null && $listSort[0] === $columnItem->key)<span class="list-sort-icon" aria-label="{{ $listSort[1] === 'asc' ? '昇順' : '降順' }}">{{ $listSort[1] === 'asc' ? '↑' : '↓' }}</span>@endif</a></th>
                        @else
                            <th>{{ $column['heading'] }}</th>
                        @endif
                    @endforeach
                    @isset($rowActions)
                        <th>{{ $rowActions['heading'] }}</th>
                    @endisset
                </tr>
            </thead>
            <tbody>
                @forelse ($listRows as $listRow)
                    <tr>
                        @foreach ($listColumns as $columnIndex => $column)
                            <td data-label="{{ $column['heading'] }}"@if ($column['item']->numeric()) class="cell-num"@endif>{{ $list->cell($columnIndex, $listRow) }}</td>
                        @endforeach
                        @isset($rowActions)
                            <td data-label="{{ $rowActions['heading'] }}">@include($rowActions['view'], ['row' => $listRow] + ($rowActions['with'] ?? []))</td>
                        @endisset
                    </tr>
                @empty
                    <tr><td colspan="{{ count($listColumns) + (isset($rowActions) ? 1 : 0) }}">{{ $list->definition->emptyText() }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $listRows->links('partials.list.pager') }}
</section>
@include('partials.list.settings-modal', ['list' => $list])
