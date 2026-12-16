{{-- 投稿詳細・固定ページ詳細の「携帯：合格しなかった項目」「デスクトップ：合格しなかった項目」の表の1行（partials/list/sortable-table から。D-194-04）。$row は PageSpeedRun の failed_audits の1件（categories・title・display_value・score） --}}
<td data-label="区分" class="cell-nowrap">{{ collect($row['categories'] ?? [])->map(fn ($category) => \App\Services\PageSpeed\PageSpeedReportService::AUDIT_CATEGORIES[$category] ?? $category)->implode(' / ') }}</td>
<td data-label="項目">{{ $row['title'] }}</td>
<td data-label="値">{{ $row['display_value'] ?? '' }}</td>
<td data-label="点数" class="cell-num cell-nowrap">{{ isset($row['score']) ? number_format((float) $row['score'] * 100) : '' }}</td>
