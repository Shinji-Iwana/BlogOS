{{--
    選択のポップアップ（モード「選択」。題名の左は虫眼鏡のアイコン、ボタンは「選択」「キャンセル」。D-153-07。docs/BLOGOS_UI.md 4-2・3-9）。
    条件パネルの、1対1のテーブルの名前の項目の虫眼鏡のボタンから開く。題名は項目の見出し。
    「名称で絞る」（含む）と、チェックの列と名称の列の表。見出しのチェックで、出ている行だけを全てチェック / 全て外す（AB。一部だけなら「―」）。
    前に選んだものは、チェックした状態で開く。「選択」はいつも押せる（何もチェックしていなければ、指定なしに戻す。W）。
    選んだものは、条件パネルの押せない入力欄に「 / 」でつないで出す。検索は「検索」を押したとき。
    何も変えないため、送るボタンのアイコン（4-4）は付けない。動きは public/js/list-settings.js。
    パネルの切り抜きに閉じ込められないよう、パネルの外に置く。受け取る値：$list
--}}
<div id="{{ $list->domId() }}-pick" class="blog-switch-modal site-modal list-pick-modal" data-modal-mode="select" data-list-pick-modal>
    <div class="blog-switch-dialog">
        @include('partials.modal-title', ['title' => ''])
        <p class="text-muted list-pick-note">チェックしたものを、条件に入れます（複数選べます。何もチェックせずに「選択」を押すと、指定なしに戻します）。</p>
        <label class="modal-field list-pick-filter">
            <span class="modal-label">名称で絞る</span>
            <input type="text" placeholder="含む" data-pick-filter>
        </label>
        <div class="list-pick-box">
            <table class="data list-pick-table">
                <thead><tr><th class="list-pick-check"><input type="checkbox" title="全てチェック / 全て外す" aria-label="全てチェック / 全て外す" data-pick-all></th><th>名称</th></tr></thead>
                <tbody data-pick-rows></tbody>
            </table>
        </div>
        <div class="blog-switch-actions">
            <button type="button" data-pick-apply>選択</button>
            <button type="button" class="btn-secondary" data-modal-close>キャンセル</button>
        </div>
    </div>
</div>
