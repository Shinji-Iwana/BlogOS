{{-- インデックスの登録状態の一覧の行ごとの操作：「AIで改修案を作る」（D-37・D-193-03）。$row->__id は登録状態の ID、$definition は一覧の定義（IndexStatusList） --}}
@php $indexStatus = $definition->status($row); @endphp
@if ($indexStatus)
    <a href="{{ route('ai.generations.create', ['mode' => 'revision', 'target' => ($indexStatus->post_id ? 'posts:' . $indexStatus->post_id : 'pages:' . $indexStatus->page_id)]) }}">AIで改修案を作る</a>
@endif
