{{-- PageSpeed Insights情報の「多い問題」の表の1行（partials/list/sortable-table から。$row は PageSpeedReportService::frequentFailures() の1件） --}}
<td data-label="項目">{{ $row['title'] }}</td>
<td data-label="区分" style="white-space:nowrap;">{{ implode(' / ', array_map(fn ($key) => \App\Services\PageSpeed\PageSpeedReportService::AUDIT_CATEGORIES[$key] ?? $key, $row['categories'])) }}</td>
<td data-label="記事の数" class="cell-num">{{ number_format($row['count']) }}件</td>
