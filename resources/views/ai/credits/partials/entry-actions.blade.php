{{-- 「登録の記録」の一覧の行ごとの操作：登録の誤りを直すときの削除（D-182-01。以前の表の右端の列と同じ）。$row->__id は ai_credit_entries.id --}}
<form method="POST" action="{{ route('ai.credits.destroy', ['id' => $row->__id]) }}" onsubmit="return confirm('この記録を削除しますか？（登録の誤りを直すとき）');">
    @csrf
    @method('DELETE')
    @include('partials.selected-blog-field')
    <button type="submit">@include('partials.button-icon', ['to' => 'blogos'])削除</button>
</form>
