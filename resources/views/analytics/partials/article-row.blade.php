{{-- 分析の「記事ごと」の表の1行（partials/list/sortable-table から。D-183-01）。$row は GoogleMetricRepository::articleTotals() の1件に、記事（article）を足したもの --}}
<td data-label="記事">
    @if ($row->article)
        <a href="{{ route('articles.show', ['type' => $row->post_id ? 'posts' : 'pages', 'id' => $row->article->id]) }}">{{ $row->article->title_raw ?: '（タイトルなし）' }}</a>
        @if ($row->article->wordpress_deleted_at)（削除済み）@endif
    @endif
</td>
<td data-label="表示回数" class="cell-num cell-nowrap">{{ number_format($row->views) }}</td>
<td data-label="クリック" class="cell-num cell-nowrap">{{ number_format($row->clicks) }}</td>
<td data-label="検索での表示回数" class="cell-num cell-nowrap">{{ number_format($row->impressions) }}</td>
<td data-label="CTR" class="cell-num cell-nowrap">{{ $row->impressions > 0 ? round($row->clicks / $row->impressions * 100, 2) . '%' : '-' }}</td>
<td data-label="平均掲載順位" class="cell-num cell-nowrap">{{ $row->position !== null ? round($row->position, 1) : '-' }}</td>
<td data-label="収益" class="cell-num cell-nowrap">{{ $row->earnings > 0 ? number_format($row->earnings, 2) : '-' }}</td>
