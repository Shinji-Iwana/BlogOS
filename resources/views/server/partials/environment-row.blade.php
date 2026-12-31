{{-- XServer情報の「環境点検」の表の1行（partials/list/sortable-table から。$row は App\Models\EnvironmentCheck）。
     対象は短い名前と「?」（括弧の中の説明はツールチップ。D-222-06。名前は EnvironmentCheck::TARGET_NAMES） --}}
@php
    $environmentTarget = \App\Models\EnvironmentCheck::TARGET_NAMES[$row->target] ?? null;
@endphp
<td data-label="対象">@if ($environmentTarget){{ $environmentTarget[0] }} @include('partials.tip', ['tip' => $environmentTarget[1]])@else{{ $row->label }}@endif</td>
<td data-label="今の版">{{ $row->current_version ?? '-' }}</td>
<td data-label="同じ系列の最新">{{ $row->latest_version ?? '-' }}</td>
<td data-label="サポート終了" style="white-space:nowrap;">{{ $row->support_until ? \App\Support\DisplayTime::date($row->support_until) : '-' }}</td>
<td data-label="状態" style="white-space:nowrap;">
    <span class="{{ ['security' => 'text-error', 'support' => 'text-warn', 'unknown' => 'text-warn', 'info' => 'text-muted'][$row->level] ?? '' }}">{{ $row->levelLabel() }}</span>
</td>
<td data-label="すること・説明" style="max-width:420px;">
    {!! nl2br(e($row->message ?? '')) !!}
    @if (! empty($row->details['advisories']))
        <ul>
            @foreach ($row->details['advisories'] as $advisory)
                <li>{{ $advisory['package'] }}（{{ $advisory['severity'] ?? '不明' }}）：{{ $advisory['title'] }}@if ($advisory['cve']) {{ $advisory['cve'] }}@endif</li>
            @endforeach
        </ul>
    @endif
</td>
