{{--
    お知らせ（notices。ヘッダーのお知らせのボタン・メニューの「履歴 → お知らせ」。D-74）

    要対応・注意のお知らせを、新しい順に出す。チェックを入れて「確認」を押すと確認済みにする（一覧からは消さない）。
    内容が変わって新しいお知らせを記録した前のものには「変動」、問題がなくなったものには「解消」を添える。
    要対応・注意は、行の色（要対応は薄い赤、注意は薄い黄。D-74-08）で表す（以前のアークリアクターの絵の列はなくした。D-74-09）。
--}}

@extends('layouts.app')

@section('content')

    <h1>お知らせ @include('partials.tip', ['tip' => "要対応・注意のお知らせの記録です（トップページを開いたときと、定期実行が終わったときに更新します）。\nチェックを入れて「確認」を押すと、確認済みにします（一覧からは消えません）。\n内容（件数など）が変わったときは、新しいお知らせとして記録し、前のお知らせに「変動」を添えます。問題がなくなったときは「解消」を添えます。\nヘッダーのお知らせの数は、変動も解消もしていない、未確認のお知らせの数です。"])</h1>


    {{-- 最後に、今の状態とお知らせの記録を照合した日時（トップページを開いたとき・定期実行が終わったとき） --}}
    @include('partials.history-last', ['label' => '最後の照合', 'at' => $checkedAt, 'result' => '成功'])

    @include('partials.flash')

    {{-- 条件パネル・一覧パネルは、表示項目の設定で決める（一覧パネルの設定（歯車）のアイコン。D-153。docs/BLOGOS_UI.md 3-9） --}}
    @include('partials.list.filter-panel', ['list' => $list])
    @include('partials.list.list-panel', ['list' => $list, 'rowActions' => ['heading' => '確認', 'view' => 'notices.partials.confirm-check', 'with' => ['confirmedIds' => $confirmedIds]], 'after' => 'notices.partials.confirm-form'])

    <script>
        // ヘッダーのお知らせの数を、数え直した数にする（確認済みにした後に開き直したとき。
        // トップページの横の画面のパネルの中で開いているときは、トップページのヘッダーの数も直す）
        (function () {
            const count = {{ (int) $openCount }};
            const update = (doc) => {
                const wrap = doc.querySelector('.notice-wrap');
                if (!wrap) {
                    return;
                }
                let badge = wrap.querySelector('.notice-badge');
                if (count > 0) {
                    if (!badge) {
                        badge = doc.createElement('span');
                        badge.className = 'notice-badge';
                        badge.setAttribute('aria-hidden', 'true');
                        wrap.appendChild(badge);
                    }
                    badge.textContent = count > 99 ? '99+' : String(count);
                } else if (badge) {
                    badge.remove();
                }
                const link = wrap.querySelector('.notice-button');
                const label = 'お知らせ' + (count > 0 ? '（未確認 ' + count + '件）' : '');
                if (link) {
                    link.title = label;
                    link.setAttribute('aria-label', label);
                }
            };
            update(document);
            try {
                if (window.parent !== window) {
                    update(window.parent.document);
                }
            } catch (e) {
                // 別のサイトの中に開かれているときは、何もしない
            }
        })();

        // 見出しのチェックボックスで、このページの未確認のお知らせを全て選ぶ・外す
        document.querySelectorAll('.notice-check-all').forEach((all) => all.addEventListener('change', () => {
            document.querySelectorAll('input[name="ids[]"][form="notice-confirm-form"]').forEach((box) => { box.checked = all.checked; });
        }));
        // 一覧のページ送りで表を入れ替えたら（D-215-01）、「このページを全て選ぶ」を外す（入れ替えた行は、選んでいない）
        document.addEventListener('blogos:list-replaced', () => document.querySelectorAll('.notice-check-all').forEach((all) => { all.checked = false; }));
    </script>

@endsection
