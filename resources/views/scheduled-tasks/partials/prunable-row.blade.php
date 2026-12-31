{{-- 定期実行「古い記録の削除」の詳細の「古い記録の削除」パネルの表の1行（partials/list/sortable-table から。$row は ServerStatusService::prunable() の1件。D-188-04。以前は XServer情報のパネル） --}}
<td data-label="記録">{{ $row['label'] }}<br><span class="text-muted">{{ $row['table'] }}</span></td>
<td data-label="削除する条件">{{ $row['rule'] }}</td>
<td data-label="件数" class="cell-num">{{ number_format($row['rows']) }}</td>
<td data-label="一番古い記録">{{ $row['oldest'] ? \App\Support\DisplayTime::format($row['oldest'], \App\Support\DisplayTime::DATE) : '-' }}</td>
<td data-label="今削除の対象" class="cell-num">{{ number_format($row['prunable']) }}</td>
