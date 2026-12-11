{{-- XServer情報の「バックアップ」の表の1行（partials/list/sortable-table から。$row は App\Models\Backup、$size は容量の書き方） --}}
<td data-label="状態" style="white-space:nowrap;">
    <span class="{{ [\App\Models\Backup::FAILED => 'text-error', \App\Models\Backup::RUNNING => 'text-warn'][$row->status] ?? '' }}">{{ $row->statusLabel() }}</span>
    @if ($row->status === \App\Models\Backup::SUCCEEDED)
        <br><span class="{{ $row->downloaded_at ? 'text-muted' : 'text-warn' }}">{{ $row->downloaded_at ? 'ダウンロード済み' : '未ダウンロードあり' }}</span>
    @endif
</td>
<td data-label="ファイル（押すとダウンロード）">
    @if ($row->status === \App\Models\Backup::SUCCEEDED)
        <ul>
            @foreach ($row->files as $file)
                <li>
                    {{-- download：画面を移らないため、ロード中の表示を出さない（D-163-01） --}}
                    <a href="{{ route('server.backups.download', ['backup' => $row->id, 'key' => $file['key']]) }}" download>{{ $file['label'] }}</a>
                    （{{ $size($file['bytes']) }}）
                    @if ($file['downloaded_at'])<span class="text-muted">ダウンロード済み</span>@endif
                </li>
            @endforeach
        </ul>
    @endif
    @if ($row->message)
        <span class="{{ $row->status === \App\Models\Backup::FAILED ? 'text-error' : 'text-muted' }}">{!! nl2br(e($row->message)) !!}</span>
    @endif
</td>
<td data-label="合計" class="cell-num" style="white-space:nowrap;">{{ $row->total_bytes !== null ? $size($row->total_bytes) : '-' }}</td>
<td data-label="作った日時" style="white-space:nowrap;">{{ \App\Support\DisplayTime::format($row->finished_at ?? $row->started_at, 'Y-m-d H:i') }}</td>
