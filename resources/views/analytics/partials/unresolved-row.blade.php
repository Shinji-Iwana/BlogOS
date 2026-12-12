{{-- 分析の「記事に対応付けられなかったページ」の表の1行（partials/list/sortable-table から。D-183-02）。$row は GoogleMetricRepository::unresolvedUrls() の1件 --}}
<td data-label="ページ">{{ \App\Support\UrlLink::html($row->url) }}</td>
<td data-label="表示回数（GA4）" class="cell-num cell-nowrap">{{ number_format($row->value) }}</td>
