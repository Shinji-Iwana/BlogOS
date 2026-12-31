{{-- XServer情報の DB の「テーブルごとの件数と容量」の表の1行（partials/list/sortable-table から。$row は ServerStatusService::database() の tables の1件）。
     日本語名の後のテーブル名は、括弧を付けず、薄い色で次の行に出す（ファイルの表のフォルダと同じ「日本語名の行・英語の行」の形。D-217-03・D-222-04） --}}
@php
    $wordpressTable = $wordpressTables[$row['name']] ?? null;
@endphp
@if ($wordpressTable)
    {{-- ほかのテーブルと同じく、BlogOS の DB のテーブルの一覧へつなぐ（D-131-01） --}}
    <td data-label="テーブル"><a href="{{ route('database.blogos-db.index', ['table' => $row['name']]) }}">{{ $wordpressTable['label'] }}</a><br><span class="text-muted">{{ $row['name'] }}</span></td>
@elseif ($wordpressTables !== [])
    {{-- BlogOS の DB のほかのテーブルも「日本語名 テーブル名」で、日本語名を一覧へのリンクにする（日本語名がなければテーブル名のリンク。D-80） --}}
    <td data-label="テーブル"><a href="{{ route('database.blogos-db.index', ['table' => $row['name']]) }}">{{ \App\Support\DatabaseTables::label($row['name']) ?? $row['name'] }}</a>@if (\App\Support\DatabaseTables::label($row['name']))<br><span class="text-muted">{{ $row['name'] }}</span>@endif</td>
@elseif ($wp)
    @php
        $wpLabel = $wp->label($database['name'], $row['name']);
    @endphp
    <td data-label="テーブル"><a href="{{ route('database.wordpress-db.index', ['schema' => $database['name'], 'table' => $row['name']]) }}">{{ $wpLabel ?? $row['name'] }}</a>@if ($wpLabel)<br><span class="text-muted">{{ $row['name'] }}</span>@endif</td>
@else
    <td data-label="テーブル">{{ $row['name'] }}</td>
@endif
<td data-label="件数" class="cell-num">{{ number_format($row['rows']) }}</td>
<td data-label="容量（データと索引）" class="cell-num">{{ $size($row['bytes']) }}</td>
