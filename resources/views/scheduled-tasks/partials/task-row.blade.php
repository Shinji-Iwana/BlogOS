{{--
    画面「定期実行」の一覧の1行（partials/list/sortable-table から。D-180-01）。$row は ScheduledTaskController::taskRows() の1件。
    無効の定期実行は、「操作」の列のほかを薄くする（.schedule-row-disabled）。
    右端の「操作」の列（D-219-02。以前の列の名前は「即時実行」）の「即時実行」は、確認のポップアップ（scheduled-tasks/run-modal）を開く。料金がかかるため今すぐ実行できないものは「-」（D-180-02）
--}}
@php
    $taskCell = $row['enabled'] ? '' : 'schedule-row-disabled';
@endphp
<td data-label="定期実行" class="{{ $taskCell }}"><a href="{{ route('scheduled-tasks.show', ['key' => $row['key']]) }}">{{ $row['label'] }}</a></td>
<td data-label="有効 / 無効" class="{{ trim('list-col-toggle ' . $taskCell) }}">@include('scheduled-tasks.partials.enabled')</td>
<td data-label="いつ" class="{{ $taskCell }}">{{ $row['when'] }}@foreach ($row['warnings'] as $warning)<br><span class="text-error">順番の注意：{{ $warning }}</span>@endforeach</td>
<td data-label="次回実行" class="{{ $taskCell }}">{{ $row['next'] }}</td>
<td data-label="前回実行" class="{{ $taskCell }}">@include('scheduled-tasks.partials.last-run')</td>
<td data-label="操作" class="list-col-actions">
    @if ($row['task']['manual'])
        <button type="button" class="btn-secondary" data-modal-open="{{ \App\Support\ScheduledTasks::runModalId($row['key']) }}">即時実行</button>
    @else
        -
    @endif
</td>
