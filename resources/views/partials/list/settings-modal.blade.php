{{--
    一覧の表示項目のポップアップ（編集のモード。更新・キャンセル。D-153-02。docs/BLOGOS_UI.md 3-9）。
    一覧のパネルの題名の行の設定（歯車）のアイコンから開く。表を左右に並べるため、幅は 1100px（ほかのポップアップは 720px。L）。
    左：「テーブル」の選ぶ欄（一覧の対象・1対1（2つ先まで）・1対多（集計だけ）・計算した項目）と、そのテーブルの項目（項目名・日本語名）。
    右：表示項目（テーブル名.項目名・日本語名・表示ラベル（空なら日本語名）・検索可）。上から順に、表の左から並べる。
    → で左から右へ、← で右から左へ移す（スマホは ↓・↑。K）。↑↓ で並べ替える。左右の表は、それぞれ1件だけ選べる。
    ID（変更履歴は ID と更新日時）は外せない（鍵のアイコン。一番上のまま）。条件パネルのない一覧（変更履歴パネル）は「検索可」を出さない（D-153-12）。開くたびに、保存してある設定から始める（キャンセルで閉じると、変えた分は捨てる）。
    「更新」で設定を JSON にして送る（PUT /list-settings/{一覧のキー}。BlogOS の中だけを変える）。動きは public/js/list-settings.js。
    パネルの切り抜きに閉じ込められないよう、パネルの外に置く。受け取る値：$list
--}}
@php $listDom = $list->domId(); @endphp
<div id="{{ $listDom }}-settings" class="blog-switch-modal site-modal list-settings-modal" data-modal-mode="edit" data-list-settings>
    <div class="blog-switch-dialog list-settings-dialog">
        {{-- 題名は「○○一覧表示項目」（どの一覧の設定かを題名で分かるようにする。説明の文は置かない） --}}
        @include('partials.modal-title', ['title' => $list->definition->title() . '表示項目'])
        <form method="POST" action="{{ route('list-settings.update', ['key' => $list->definition->key()]) }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="settings" value="" data-ls-value>
            <script type="application/json" data-ls-data>@json($list->modalData())</script>
            <div class="ls-layout">
                <div class="ls-side">
                    <label class="modal-field">
                        <span class="modal-label">テーブル</span>
                        <select data-ls-table></select>
                    </label>
                    <div class="ls-box">
                        <table class="data ls-list">
                            <thead><tr><th>項目名</th><th>日本語名</th></tr></thead>
                            <tbody data-ls-source></tbody>
                        </table>
                    </div>
                </div>
                <div class="ls-buttons ls-move">
                    <button type="button" class="btn-secondary" data-ls-add title="表示項目に足す" aria-label="表示項目に足す"><span class="ls-pc">→</span><span class="ls-sp">↓</span></button>
                    <button type="button" class="btn-secondary" data-ls-remove title="表示項目から外す" aria-label="表示項目から外す"><span class="ls-pc">←</span><span class="ls-sp">↑</span></button>
                </div>
                <div class="ls-side">
                    <div class="modal-field">
                        <span class="modal-label">表示項目</span>
                        <div class="ls-head-text text-muted">上から順に、一覧の左から並べます</div>
                    </div>
                    <div class="ls-box">
                        <table class="data ls-list">
                            <thead><tr><th>テーブル名.項目名</th><th>日本語名</th><th>表示ラベル</th>@if ($list->definition->filterable())<th>検索可</th>@endif</tr></thead>
                            <tbody data-ls-target></tbody>
                        </table>
                    </div>
                </div>
                <div class="ls-buttons">
                    <button type="button" class="btn-secondary" data-ls-up title="上へ" aria-label="上へ">↑</button>
                    <button type="button" class="btn-secondary" data-ls-down title="下へ" aria-label="下へ">↓</button>
                </div>
            </div>
            <div class="blog-switch-actions">
                @include('partials.modal-submit', ['mode' => \App\Support\ModalMode::EDIT])
                <button type="button" class="btn-secondary" data-modal-close>キャンセル</button>
            </div>
        </form>
    </div>
</div>
@once
    <script src="{{ asset('js/list-settings.js') }}?v={{ @filemtime(public_path('js/list-settings.js')) }}" defer></script>
@endonce
