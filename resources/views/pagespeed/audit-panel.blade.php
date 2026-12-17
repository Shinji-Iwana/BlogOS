{{--
    「合格しなかった項目」パネル（D-194-04・D-196-01）。最新の測定の結果の、合格しなかった項目の共通の表（partials/list/sortable-table）。
    PageSpeed Insights詳細（記事ごと。携帯・デスクトップ）と、PageSpeed Insights情報（トップページ）で使う。
    受け取る値：$title（パネルの題名）、$run（最新の測定。PageSpeedRun|null）、$list（PageSpeedReportService::auditList の SortableList）
    測っていないときも、パネルを出す（「まだ測っていません。」と0件の表）
--}}
<section class="panel">
<h2>{{ $title }}</h2>
<p class="text-muted">@if ($run)最新の測定（{{ \App\Support\DisplayTime::format($run->started_at, 'Y-m-d H:i') }}）の結果です。点数は 0〜100（90 以上で合格）。@else まだ測っていません。@endif</p>
@include('partials.list.sortable-table', [
    'list'    => $list,
    'columns' => [['heading' => '区分', 'key' => 'category'], ['heading' => '項目', 'key' => 'title'], ['heading' => '値', 'key' => 'value'], ['heading' => '点数', 'key' => 'score']],
    'row'     => 'pagespeed.partials.audit-row',
])
</section>
