{{-- 内部リンクの確認の、リンク切れ・古い URL・カテゴリへのリンクの表の1行（partials/list/sortable-table から。D-193-05）。$row は InternalLinkChecker の1件（source・link・fix・reason） --}}
<td data-label="リンク元の記事" style="max-width:320px;"><a href="{{ route('articles.show', ['type' => $row['source'] instanceof \App\Models\Post ? 'posts' : 'pages', 'id' => $row['source']->id]) }}">{{ $row['source']->title_raw ?: '（タイトルなし）' }}</a>@if ($row['source']->status !== 'publish')（{{ $row['source']->status }}）@endif</td>
<td data-label="リンクの文字" style="max-width:220px;">{{ $row['link']->anchor_text }}</td>
<td data-label="URL" style="word-break:break-all; max-width:280px;">{{ \App\Support\UrlLink::html($row['link']->target_url) }}@if ($row['fix'])<br>→ {{ \App\Support\UrlLink::html($row['fix']) }}@endif</td>
<td data-label="内容" style="max-width:320px;">{{ $row['reason'] }}</td>
