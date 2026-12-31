{{--
    定期実行の詳細（D-180-01）。URL は /scheduled-tasks/{key}（例：/scheduled-tasks/blogs:sync）。画面「定期実行」の一覧の名前から開く。
    「詳細」パネルに、設定の値を項目名と値の2列の表で出す（パネルの幅いっぱい。ほかの詳細の画面と同じ形）。
    題名の行の右端の編集のアイコンで、設定のポップアップ（scheduled-tasks/modal。記事の再評価は ai/settings/reevaluation-modal。layouts/header にある）を開く。
    表の下の右端に「即時実行」（今すぐ実行できるものだけ）。押すと確認のポップアップ（scheduled-tasks/run-modal）を開く（D-180-02）。
    「詳細」パネルの下に、定期実行ごとの対象のパネルを出す（表は共通の一覧の表。partials/list/sortable-table。D-177-01）：
    ・記事の再評価：「今日の時点で対象になる記事」（選択中のブログ。以前は画面「AIの設定」。D-188-03）
    ・古い記録の削除：「古い記録の削除」（消す記録ごとの件数と今削除の対象。以前は画面「XServer情報」。D-188-04）
    一番下に「履歴」パネル：この定期実行の記録だけ（共通の一覧パネル。一覧の定義は App\Support\ListSettings\Definitions\ScheduledTaskDetailRunList。D-189-05）。
    全ての定期実行の記録は、上のリンクの「定期実行履歴」（「前回実行」の欄の同じリンクはなくした。D-189-05）
--}}

@extends('layouts.app')

@section('content')

    @php
        $task = $row['task'];
    @endphp

    <h1>定期実行：{{ $row['label'] }}</h1>

    <p><a href="{{ route('scheduled-tasks.index') }}">定期実行</a> / <a href="{{ route('scheduled-tasks.runs') }}">定期実行履歴</a></p>

    {{-- 設定のポップアップの誤りは、ポップアップの中に出す --}}
    @unless (old('_form') === \App\Support\ScheduledTasks::modalId($row['key']) && $errors->any())
        @include('partials.flash')
    @endunless

    <section class="panel">
    @include('partials.panel-title', ['title' => '詳細', 'editModal' => \App\Support\ScheduledTasks::modalId($row['key'])])
    <table class="data detail-table" style="width:100%;">
        <tr><th>定期実行</th><td>{{ $row['label'] }}</td></tr>
        <tr><th>内容</th><td>{{ $task['description'] }}</td></tr>
        <tr><th>有効 / 無効</th><td>@include('scheduled-tasks.partials.enabled')</td></tr>
        <tr><th>いつ</th><td>{{ $row['when'] }}@foreach ($row['warnings'] as $warning)<br><span class="text-error">順番の注意：{{ $warning }}</span>@endforeach</td></tr>
        <tr><th>次回実行</th><td>{{ $row['next'] }}</td></tr>
        <tr><th>前回実行</th><td>@include('scheduled-tasks.partials.last-run')</td></tr>
        <tr><th>数える件数</th><td>{{ $task['counts'] ?? '-' }}</td></tr>
        <tr><th>即時実行</th><td>{{ $task['manual'] ? 'できる' : 'できない（料金がかかるため。定期実行だけで動きます）' }}</td></tr>
    </table>
    @if ($task['manual'])
        <div class="panel-actions">
            <button type="button" class="btn-secondary" data-modal-open="{{ \App\Support\ScheduledTasks::runModalId($row['key']) }}">即時実行</button>
        </div>
    @endif
    </section>

    {{-- 記事の再評価：今日の時点で対象になる記事（有効・無効にかかわらず出す。D-25・D-188-03） --}}
    @if ($row['key'] === 'ai:auto-reevaluate')
        <section class="panel">
        @include('partials.panel-title', ['title' => '今日の時点で対象になる記事'])
        @if ($reevaluationBlog)
            <p class="text-muted">
                記事の再評価を有効にしていれば、このうち{{ min($targetTotal, $remaining) }}件を次の実行で再評価します（今日の残り {{ $remaining }}件。{{ $reevaluationBlog->display_name }}）。
                今すぐまとめて評価する場合は、<a href="{{ route('ai.batches.create', ['mode' => 'quality_diagnosis', 'target' => 'needs_reevaluation']) }}">まとめて実行</a>から実行できます。
            </p>
            @include('partials.list.sortable-table', [
                'list'    => $targetList,
                'columns' => [['heading' => '順', 'key' => 'order'], ['heading' => '理由', 'key' => 'reason'], ['heading' => '記事', 'key' => 'article'], ['heading' => '最新の評価', 'key' => 'score'], ['heading' => '評価日', 'key' => 'evaluated']],
                'row'     => 'scheduled-tasks.partials.target-row',
                'empty'   => '対象の記事はありません。',
            ])
        @else
            <p class="text-muted">ブログを選ぶと、そのブログで今日の時点で対象になる記事を出します。</p>
        @endif
        </section>
    @endif

    {{-- 古い記録の削除：消す記録ごとの件数と今削除の対象（全ブログ共通。D-188-04） --}}
    @if ($row['key'] === 'model:prune')
        <section class="panel">
        <h2>古い記録の削除 @include('partials.tip', ['tip' => "定期実行の「古い記録の削除」が消す記録です。「今削除の対象」が 0 なら、削除は働いています（次の定期実行で消える分だけが残ります）。\n実行の記録は、メニューの「履歴 → 定期実行履歴」にあります。"])</h2>
        {{-- 表は、共通の一覧パネルと同じ見た目。見出しで並べ替え、最初は決まった記録の順（D-177-01） --}}
        @include('partials.list.sortable-table', [
            'list'    => $prunableList,
            'columns' => [['heading' => '記録', 'key' => 'label'], ['heading' => '削除する条件', 'key' => 'rule'], ['heading' => '件数', 'key' => 'rows'], ['heading' => '一番古い記録', 'key' => 'oldest'], ['heading' => '今削除の対象', 'key' => 'prunable']],
            'row'     => 'scheduled-tasks.partials.prunable-row',
        ])
        </section>
    @endif

    {{-- 履歴：この定期実行の記録だけ（定期実行履歴一覧の、内容がこの定期実行の行。D-189-05） --}}
    @include('partials.list.list-panel', [
        'list'    => $history,
        'title'   => '履歴',
        'dbUrl'   => route('database.blogos-db.index', ['table' => 'scheduled_task_runs']),
        'dbTitle' => '定期実行の記録',
    ])

    @if ($task['manual'])
        @include('scheduled-tasks.run-modal', ['taskKey' => $row['key']])
    @endif

@endsection
