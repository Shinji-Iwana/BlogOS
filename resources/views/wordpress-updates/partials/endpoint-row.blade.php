{{-- WordPress情報のパネル「API」の表の1行（partials/list/sortable-table から。$row は ApiInspectionService::RESOURCES の1件と key） --}}
<td data-label="名前"><a href="{{ route('wp-api.resources.index', $row['key']) }}">{{ $row['label'] }}</a></td>
<td data-label="パス">{{ $row['endpoint'] }}</td>
