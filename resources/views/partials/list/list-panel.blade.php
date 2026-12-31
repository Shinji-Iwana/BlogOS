{{--
    一覧のパネル（表示項目の設定をする一覧で共通。D-153。docs/BLOGOS_UI.md 3-8・3-9）。
    題名の行の右端に、モード（新規など）→ DB → 設定（歯車。表示項目のポップアップ）のアイコン（D-153-01）。
    DB のアイコンは、この一覧の検索条件を引き継いで、DB確認の一覧を開く（開く先の同じ項目の条件にする。ListTable::carryUrl。D-153-12・D-153-16）。
    一覧の対象と別のテーブルの一覧を開くとき（例：カテゴリごとのアイキャッチの、アイキャッチの設定の一覧）は、$dbCarry に false を渡して、条件を引き継がない（D-186-01）。
    上から：「検索条件」（いつもの条件と、検索した項目と値の2列の表。解除はなし。T）→「全○件」→ 表 → 「全○件を表示」（ページが複数なら「全○件中 a〜b件を表示」）とページ送り（同じ行の右端）。
    表は、表示項目の順に列を並べる（左端は ID。詳細を開くリンク）。表の高さは「見出し1行＋折り返しのない1行×15行」に固定し、超える分は表の中でスクロールし、見出しは上に残す（1ページは50件のまま。V・D-153-12・D-192-01）。
    見出しを押すと、昇順（↑）→ 降順（↓）→ 解除（覚えない。O）。行ごとの操作の列は、表示項目の外で、いつも右端（③）。
    受け取る値：$list（App\Support\ListSettings\ListTable）、$title（任意。省略時は「一覧」）、
    $createModal・$dbUrl・$dbTitle・$aiModal・$aiTitle（任意。partials/panel-title と同じ）、$dbCarry（任意。省略時は true）、
    $rowActions（任意。['heading' => 見出し, 'view' => 行ごとの部品（$row を渡す。$row->__id は行の主キー）, 'with' => ほかに渡す値]）、
    $before（任意。「全○件」の上に出す部品の名前。例：まとめて操作するフォーム）、$after（任意。ページ送りの下に出す部品の名前）、
    $pageReload（任意。true なら、ページ送りで画面ごと読み込み直す。ページの行のデータを画面のスクリプトが持つ一覧だけ。省略時は、表の中だけを入れ替える。D-215-01）。
    行の色は、定義の rowClasses（例：要対応の行は row-danger）。
    一覧の対象のテーブルに変更履歴のテーブルがあれば、このパネルの下に履歴パネル（partials/list/history-panel。題名は「履歴」。D-184-01）を出す（D-153-12）
--}}
@php
    $listRows = $list->rows();
    $listColumns = $list->columns();
    $listDom = $list->domId();
    $listConditions = $list->conditions();
    $listSort = $list->sort();
    $listRowClasses = $list->rowClasses();
@endphp
<section class="panel list-panel" id="{{ $listDom }}-panel"{!! ($pageReload ?? false) ? ' data-list-reload' : '' !!}>
    @include('partials.panel-title', [
        'title'         => $title ?? '一覧',
        'createModal'   => $createModal ?? null,
        'dbUrl'         => isset($dbUrl) ? (($dbCarry ?? true) ? $list->carryUrl($dbUrl) : $dbUrl) : null,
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
    @isset($before)
        @include($before)
    @endisset
    @include('partials.list.count', ['total' => $listRows->total()])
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
                        {{-- 行ごとの操作の列：折り返さない一番狭い幅で、中央揃え（D-219-02） --}}
                        <th class="list-col-actions">{{ $rowActions['heading'] }}</th>
                    @endisset
                </tr>
            </thead>
            <tbody>
                @forelse ($listRows as $listRow)
                    <tr{!! isset($listRowClasses[$listRow->__id ?? '']) ? ' class="' . e($listRowClasses[$listRow->__id]) . '"' : '' !!}>
                        @foreach ($listColumns as $columnIndex => $column)
                            <td data-label="{{ $column['heading'] }}"@if ($column['item']->numeric()) class="cell-num"@endif>{{ $list->cell($columnIndex, $listRow) }}</td>
                        @endforeach
                        @isset($rowActions)
                            <td data-label="{{ $rowActions['heading'] }}" class="list-col-actions">@include($rowActions['view'], ['row' => $listRow] + ($rowActions['with'] ?? []))</td>
                        @endisset
                    </tr>
                @empty
                    <tr><td colspan="{{ count($listColumns) + (isset($rowActions) ? 1 : 0) }}">{{ $list->definition->emptyText() }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $listRows->links('partials.list.pager') }}
    @isset($after)
        @include($after)
    @endisset
</section>
@include('partials.list.settings-modal', ['list' => $list])
@if ($listHistory = $list->history())
    @include('partials.list.history-panel', ['list' => $listHistory])
@endif
