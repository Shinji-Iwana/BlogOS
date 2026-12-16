{{-- タイトル・メタディスクリプションの改善の候補の「一覧」の表の1行（partials/list/sortable-table から。D-193-04）。$row は ArticleTitleController の1件（article・type・keyword・issues・指標） --}}
<td data-label="タイトル" style="max-width:360px;"><a href="{{ route('articles.show', ['type' => $row['type'], 'id' => $row['article']->id]) }}">{{ $row['article']->title_raw ?: '（タイトルなし）' }}</a></td>
<td data-label="文字数" class="cell-num cell-nowrap">{{ mb_strlen((string) $row['article']->title_raw) }}</td>
<td data-label="メインキーワード">{{ $row['keyword'] ?? '未設定' }}</td>
<td data-label="表示回数" class="cell-num cell-nowrap">{{ number_format($row['impressions']) }}</td>
<td data-label="クリック" class="cell-num cell-nowrap">{{ number_format($row['clicks']) }}</td>
<td data-label="クリック率" class="cell-num cell-nowrap">{{ $row['ctr'] !== null ? number_format($row['ctr'] * 100, 1) . '%' : '-' }}</td>
<td data-label="平均順位" class="cell-num cell-nowrap">{{ $row['position'] !== null ? number_format($row['position'], 1) : '-' }}</td>
<td data-label="取りこぼし" class="cell-num cell-nowrap">{{ $row['missed'] > 0 ? number_format($row['missed'], 1) : '-' }}</td>
<td data-label="ルールに合わない点" style="max-width:420px;">
    @if ($row['issues'] === [])
        <span class="text-ok">なし</span>
    @else
        <ul style="margin:0; padding-left:18px;">
            @foreach ($row['issues'] as $issue)
                <li>{{ $issue }}</li>
            @endforeach
        </ul>
    @endif
</td>
