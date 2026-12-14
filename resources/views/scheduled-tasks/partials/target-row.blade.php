{{-- 定期実行「記事の再評価」の詳細の「今日の時点で対象になる記事」パネルの表の1行（partials/list/sortable-table から。$row は AiBatchService::targets() の1件に、再評価する順 order を足したもの。D-188-03。以前は AIの設定のパネル） --}}
<td data-label="順" class="cell-num">{{ $row['order'] }}</td>
<td data-label="理由">{{ $row['reason']?->label() }}@if (! empty($row['priority_notes']))<br><span class="text-error" style="font-size:90%;">優先：{{ implode(' / ', $row['priority_notes']) }}</span>@endif</td>
<td data-label="記事"><a href="{{ route('articles.show', ['type' => $row['article'] instanceof \App\Models\Post ? 'posts' : 'pages', 'id' => $row['article']->id]) }}">{{ $row['article']->title_raw ?: '（タイトルなし）' }}</a></td>
<td data-label="最新の評価" class="cell-num">{{ $row['evaluation']?->score !== null ? number_format($row['evaluation']->score, 1) . '点' : '' }}</td>
<td data-label="評価日">{{ $row['evaluation'] ? \App\Support\DisplayTime::format($row['evaluation']->created_at) : '' }}</td>
