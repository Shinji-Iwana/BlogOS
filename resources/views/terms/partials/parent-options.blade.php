{{--
    親カテゴリの選ぶ欄の選択肢（D-141-01）。カテゴリの一覧と同じく、親子の順に、子は字下げと「└」で出す。
    受け取る値：$parents（CategoryTreeService::parentOptions。各カテゴリに depth がある）、$selected（選んでいる親の WordPress ID。0 は親なし）
--}}
<option value="0">（なし）</option>
@foreach ($parents as $parent)
    <option value="{{ $parent->wordpress_id }}" @selected((int) $selected === (int) $parent->wordpress_id)>{{ str_repeat('　', $parent->depth) }}{{ $parent->depth > 0 ? '└ ' : '' }}{{ $parent->name }}</option>
@endforeach
