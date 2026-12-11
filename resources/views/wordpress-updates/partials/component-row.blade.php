{{-- WordPress情報の本体・プラグイン・テーマの表の1行（partials/list/sortable-table から。$row は App\Models\WordPressComponent） --}}
<td data-label="名前">{{ $row->name }}<br><span class="text-muted">{{ $row->slug }}</span></td>
<td data-label="状態">{{ ['active' => '有効', 'inactive' => '無効'][$row->status] ?? '' }}</td>
<td data-label="インストール中">{{ $row->installed_version ?? '不明' }}</td>
<td data-label="最新">{{ $row->latest_version ?? '-' }}</td>
<td data-label="必要な PHP">{{ $row->requires_php ?? '-' }}</td>
<td data-label="お知らせ" style="max-width:360px;">
    @if ($row->update_available)
        <strong class="text-error">更新があります。</strong>
    @endif
    @if ($row->wporg_state === 'closed')
        <span class="text-error">WordPress.org で公開停止になっています（{{ $row->wporg_note }}）。今後、更新（安全上の修正を含む）は出ません。代わりの方法を検討してください。</span>
    @elseif ($row->wporg_state === 'not_found')
        <span class="text-muted">WordPress.org にありません（自作・有料のものなど）。更新は、配布元で確認してください。</span>
    @endif
    @if ($row->type === 'plugin' && $row->status === 'inactive')
        <span class="text-warn">無効のまま残っています。使わない場合は削除してください。</span>
    @endif
</td>
