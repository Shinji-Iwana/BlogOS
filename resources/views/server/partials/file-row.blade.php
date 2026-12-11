{{-- XServer情報の「ファイル」の表の1行（partials/list/sortable-table から。$row は ServerStatusService::files() の1件、$size は容量の書き方） --}}
<td data-label="フォルダ">{{ $row['label'] }}<br><span class="text-muted">{{ $row['path'] }}</span></td>
<td data-label="容量" class="cell-num">{{ $size($row['bytes']) }}</td>
<td data-label="ファイルの数" class="cell-num">{{ $row['files'] === null ? '-' : number_format($row['files']) }}</td>
