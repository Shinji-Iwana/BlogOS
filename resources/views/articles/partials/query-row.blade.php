{{-- 投稿詳細・固定ページ詳細の「Googleの指標」の「検索クエリ」の表の1行（partials/list/sortable-table から。D-193-02）。$row は GoogleMetricRepository の検索クエリの1件 --}}
<td data-label="検索クエリ">{{ $row->query }}</td>
<td data-label="クリック" class="cell-num cell-nowrap">{{ number_format($row->clicks) }}</td>
<td data-label="表示回数" class="cell-num cell-nowrap">{{ number_format($row->impressions) }}</td>
<td data-label="平均掲載順位" class="cell-num cell-nowrap">{{ $row->position !== null ? round($row->position, 1) : '-' }}</td>
