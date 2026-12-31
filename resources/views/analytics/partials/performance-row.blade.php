{{-- 記事の実績と次にやることの「一覧」の表の1行（partials/list/sortable-table から。D-193-07）。$row は ArticlePerformanceService::rows() の1件、$actions は次にやることの定義 --}}
@php
    $m = $row['metrics'];
    $p = $row['previous'];
    $evaluation = $row['evaluation'];
    $diff = $m['clicks'] - $p['clicks'];
@endphp
<td data-label="記事" style="max-width:300px;"><a href="{{ route('articles.show', ['type' => $row['type'] === 'post' ? 'posts' : 'pages', 'id' => $row['article']->id]) }}">{{ $row['article']->title_raw ?: '（タイトルなし）' }}</a></td>
<td data-label="インデックス">{{ $row['index']?->label() ?? '未確認' }}</td>
<td data-label="表示回数" class="cell-num">{{ number_format($m['impressions']) }}</td>
<td data-label="クリック" class="cell-num" style="white-space:nowrap;">{{ number_format($m['clicks']) }}@if ($p['clicks'] > 0 || $m['clicks'] > 0)<br><span class="{{ $diff < 0 ? 'text-error' : 'text-ok' }}">{{ $diff >= 0 ? '+' : '' }}{{ $diff }}</span>@endif</td>
<td data-label="クリック率" class="cell-num" style="white-space:nowrap;">
    {{ $m['impressions'] > 0 ? number_format($m['ctr'] * 100, 1) . '%' : '-' }}
    @if ($m['position'] !== null)<br><span class="text-muted">（{{ number_format(\App\Services\Google\ArticlePerformanceService::expectedCtr($m['position']) * 100, 1) }}<span class="num-unit">%</span>）</span>@endif
</td>
<td data-label="平均順位" class="cell-num">{{ $m['position'] !== null ? number_format($m['position'], 1) : '-' }}</td>
<td data-label="ページビュー" class="cell-num">{{ number_format($m['views']) }}</td>
<td data-label="エンゲージ率" class="cell-num">{{ $m['engagement_rate'] !== null ? number_format($m['engagement_rate'] * 100) . '%' : '-' }}</td>
<td data-label="アフィリエイト" class="cell-num" style="white-space:nowrap;">{{ number_format($m['affiliate_clicks']) }}@if ($m['views'] > 0 && $m['affiliate_clicks'] > 0)<br><span class="text-muted">{{ number_format($m['affiliate_clicks'] / $m['views'] * 100, 1) }}%</span>@endif</td>
<td data-label="品質評価" style="white-space:nowrap;" title="点数（下は、検索結果で選ばれるか / 検索意図）">
    @if ($evaluation)
        <a href="{{ route('evaluations.show', ['id' => $evaluation->id]) }}">{{ $evaluation->score !== null ? number_format($evaluation->score, 1) . '点' : '-' }}</a>
        @if ($evaluation->axis_scores)
            <br><span class="text-muted">{{ isset($evaluation->axis_scores['ctr']) ? number_format((float) $evaluation->axis_scores['ctr']) . '%' : '-' }} / {{ isset($evaluation->axis_scores['intent']) ? number_format((float) $evaluation->axis_scores['intent']) . '%' : '-' }}</span>
        @endif
    @else
        未評価
    @endif
</td>
<td data-label="次にやること" style="max-width:260px;">
    @foreach ($row['actions'] as $key)
        <span title="{{ $actions[$key]['advice'] }}">{{ $actions[$key]['label'] }}</span>@if (! $loop->last)<br>@endif
    @endforeach
    @if ($row['actions'] !== [])
        <br><a href="{{ route('ai.generations.create', ['mode' => 'revision', 'target' => ($row['type'] === 'post' ? 'posts:' : 'pages:') . $row['article']->id]) }}" style="font-size:90%;">改修案を作る</a>
    @endif
</td>
