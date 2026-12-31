{{-- XServer情報の「バックアップ」の表の1行（partials/list/sortable-table から。$row は App\Models\Backup、$size は容量の書き方） --}}
<td data-label="状態" style="white-space:nowrap;">
    <span class="{{ [\App\Models\Backup::FAILED => 'text-error', \App\Models\Backup::RUNNING => 'text-warn'][$row->status] ?? '' }}">{{ $row->statusLabel() }}</span>
    @if ($row->status === \App\Models\Backup::SUCCEEDED)
        <br><span class="{{ $row->downloaded_at ? 'text-muted' : 'text-warn' }}">{{ $row->downloaded_at ? 'ダウンロード済み' : '未ダウンロードあり' }}</span>
    @endif
</td>
<td data-label="ファイル（押すとダウンロード）">
    @if ($row->status === \App\Models\Backup::SUCCEEDED)
        {{-- ファイルを横に並べ、1つのファイルは「アイコン＋短い名前・容量・ダウンロードの状態」の3行（D-224-01）。全体を押すとダウンロード。元の名前はツールチップ --}}
        <div class="backup-files">
            @foreach ($row->files as $file)
                {{-- download：画面を移らないため、ロード中の表示を出さない（D-163-01） --}}
                <a href="{{ route('server.backups.download', ['backup' => $row->id, 'key' => $file['key']]) }}" download class="backup-file {{ $file['downloaded_at'] ? 'is-downloaded' : 'is-not-downloaded' }}" data-tip="{{ $file['label'] }}">
                    <span class="backup-file-name">@include('server.partials.backup-file-icon', ['backupFileKey' => $file['key']])<span>{{ \App\Models\Backup::shortLabel($file) }}</span></span>
                    <span class="backup-file-size">{{ $size($file['bytes']) }}</span>
                    <span class="backup-file-state">{{ $file['downloaded_at'] ? 'ダウンロード済み' : '未ダウンロード' }}</span>
                </a>
            @endforeach
        </div>
    @endif
    @if ($row->message)
        <span class="{{ $row->status === \App\Models\Backup::FAILED ? 'text-error' : 'text-muted' }}">{!! nl2br(e($row->message)) !!}</span>
    @endif
</td>
<td data-label="合計" class="cell-num" style="white-space:nowrap;">{{ $row->total_bytes !== null ? $size($row->total_bytes) : '-' }}</td>
<td data-label="作った日時" style="white-space:nowrap;">{{ \App\Support\DisplayTime::format($row->finished_at ?? $row->started_at) }}</td>
