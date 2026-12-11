{{-- PageSpeed Insights情報の「記事ごとの最新の結果」の表の1行（partials/list/sortable-table から。$row は App\Models\PageSpeedRun） --}}
<td data-label="記事">
    @if ($row->post_id)
        <a href="{{ route('articles.show', ['type' => 'posts', 'id' => $row->post_id]) }}">{{ $row->targetLabel() }}</a>
    @elseif ($row->page_id)
        <a href="{{ route('articles.show', ['type' => 'pages', 'id' => $row->page_id]) }}">{{ $row->targetLabel() }}</a>
    @else
        {{ $row->targetLabel() }}
    @endif
</td>
<td data-label="パフォーマンス">{{ $row->performance_score }}</td>
<td data-label="ユーザー補助">{{ $row->accessibility_score }}</td>
<td data-label="おすすめの方法">{{ $row->best_practices_score }}</td>
<td data-label="SEO">{{ $row->seo_score }}</td>
<td data-label="LCP" style="white-space:nowrap;">{{ $row->lcp_ms !== null ? number_format($row->lcp_ms / 1000, 1) . '秒' : '' }}</td>
<td data-label="CLS">{{ $row->cls !== null ? number_format($row->cls, 3) : '' }}</td>
<td data-label="TBT" style="white-space:nowrap;">{{ $row->tbt_ms !== null ? number_format($row->tbt_ms) . 'ms' : '' }}</td>
<td data-label="実際の利用者" style="white-space:nowrap;">{{ $row->field_category ? (\App\Models\PageSpeedRun::FIELD_CATEGORIES[$row->field_category] ?? $row->field_category) : '' }}</td>
<td data-label="測定日時" style="white-space:nowrap;">{{ \App\Support\DisplayTime::format($row->started_at, 'Y-m-d H:i') }}</td>
