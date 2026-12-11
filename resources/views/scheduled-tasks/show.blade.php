{{--
    定期実行の詳細（D-180-01）。URL は /scheduled-tasks/{key}（例：/scheduled-tasks/blogs:sync）。画面「定期実行」の一覧の名前から開く。
    「詳細」パネルに、設定の値を項目名と値の2列の表で出す（パネルの幅いっぱい。ほかの詳細の画面と同じ形）。
    題名の行の右端の編集のアイコンで、設定のポップアップ（scheduled-tasks/modal。記事の再評価は ai/settings/reevaluation-modal。layouts/header にある）を開く。
    表の下の右端に「即時実行」（今すぐ実行できるものだけ）。押すと確認のポップアップ（scheduled-tasks/run-modal）を開く（D-180-02）。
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
        <tr><th>有効</th><td>@include('scheduled-tasks.partials.enabled')</td></tr>
        <tr><th>いつ</th><td>{{ $row['when'] }}@foreach ($row['warnings'] as $warning)<br><span class="text-error">順番の注意：{{ $warning }}</span>@endforeach</td></tr>
        <tr><th>次回実行</th><td>{{ $row['next'] }}</td></tr>
        <tr><th>前回実行</th><td>@include('scheduled-tasks.partials.last-run') <a href="{{ route('scheduled-tasks.runs') }}">定期実行履歴</a></td></tr>
        <tr><th>数える件数</th><td>{{ $task['counts'] ?? '-' }}</td></tr>
        <tr><th>即時実行</th><td>{{ $task['manual'] ? 'できる' : 'できない（料金がかかるため。定期実行だけで動きます）' }}</td></tr>
    </table>
    @if ($task['manual'])
        <div class="panel-actions">
            <button type="button" class="btn-secondary" data-modal-open="{{ \App\Support\ScheduledTasks::runModalId($row['key']) }}">即時実行</button>
        </div>
    @endif
    </section>

    @if ($task['manual'])
        @include('scheduled-tasks.run-modal', ['taskKey' => $row['key']])
    @endif

@endsection
