{{--
    お知らせの記録の、確認済みにするフォーム（一覧のパネルのページ送りの下）。表の右端のチェック（notices.partials.confirm-check）を送る。
    「このページを全て選ぶ」で、このページの未確認のお知らせを全て選ぶ・外す
--}}
<form method="POST" action="{{ route('notices.confirm') }}" id="notice-confirm-form" class="notice-form">
    @csrf
    <p class="notice-actions">
        <label><input type="checkbox" class="notice-check-all"> このページを全て選ぶ</label>
        <button type="submit">@include('partials.button-icon', ['to' => 'blogos'])確認</button>
    </p>
</form>
