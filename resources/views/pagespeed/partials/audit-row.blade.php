{{-- 「合格しなかった項目」パネルの表の1行（pagespeed/audit-panel の partials/list/sortable-table から。D-194-04・D-196-01）。$row は PageSpeedRun の failed_audits の1件（categories・title・display_value・score） --}}
<td data-label="区分" class="cell-nowrap">{{ collect($row['categories'] ?? [])->map(fn ($category) => \App\Services\PageSpeed\PageSpeedReportService::AUDIT_CATEGORIES[$category] ?? $category)->implode(' / ') }}</td>
<td data-label="項目">{{ $row['title'] }}</td>
<td data-label="値">{{ \App\Support\NumUnit::html($row['display_value'] ?? '') }}</td>
<td data-label="点数" class="cell-num cell-nowrap">{{ isset($row['score']) ? number_format((float) $row['score'] * 100) : '' }}</td>
