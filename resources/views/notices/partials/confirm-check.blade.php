{{--
    お知らせの記録の、行ごとの操作の列（いつも右端。D-153 の ③）：確認済みにするチェック（確認済みのお知らせには出さない）。
    チェックは、一覧のパネルの下の「確認」のフォーム（notices.partials.confirm-form）で送る（form 属性）。
    受け取る値：$row（一覧の行。__id はお知らせの ID）、$confirmedIds（このページの確認済みのお知らせの ID）
--}}
@unless (in_array((int) $row->__id, $confirmedIds, true))
    <input type="checkbox" name="ids[]" value="{{ $row->__id }}" form="notice-confirm-form" aria-label="確認済みにする">
@endunless
