{{-- 内部リンクの確認の「孤立記事」「ロードマップに載っていない記事」「内部リンクがない記事」の表の1行（partials/list/sortable-table から。D-197-02）。$row は InternalLinkChecker の記事の行（article・reason） --}}
<td data-label="記事" style="max-width:420px;"><a href="{{ route('articles.show', ['type' => $row['article'] instanceof \App\Models\Post ? 'posts' : 'pages', 'id' => $row['article']->id]) }}">{{ $row['article']->title_raw ?: '（タイトルなし）' }}</a>@if ($row['article']->status !== 'publish')（{{ $row['article']->status }}）@endif</td>
<td data-label="内容">{{ $row['reason'] }}</td>
