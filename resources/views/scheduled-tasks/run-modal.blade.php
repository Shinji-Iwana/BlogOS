{{--
    即時実行の確認のポップアップ（D-180-02。以前はブラウザの確認（window.confirm）だった。D-63-09）。
    画面「定期実行」の一覧・詳細の「即時実行」ボタンで開く（data-modal-open="scheduled-blogs-sync-run-modal" など。ScheduledTasks::runModalId）。
    ほかのポップアップと同じ形。ただし題名の左にアイコン（モード・定期実行）は付けない（data-modal-mode を付けない。D-180-03。docs/BLOGOS_UI.md 4-2 の例外）。
    「今すぐ実行しますか？」と、何を実行するか（定期実行・内容）の2列の表を出す。
    送ると scheduled-tasks.run で Queue に登録し、開いていた画面に戻る。送るボタンは BlogOS の中だけを変えるため、BlogOS のアイコンを付ける（4-4）。
    受け取る値：$taskKey（App\Support\ScheduledTasks のキー。今すぐ実行できる（manual）もの）
--}}
<div
    id="{{ \App\Support\ScheduledTasks::runModalId($taskKey) }}"
    class="blog-switch-modal site-modal schedule-run-modal"
>

    <div
        class="blog-switch-dialog"
    >

        @include('partials.modal-title', ['title' => '即時実行'])

        <form
            method="POST"
            action="{{ route('scheduled-tasks.run', ['key' => $taskKey]) }}"
        >

            @csrf

            <p>今すぐ実行しますか？</p>

            <table class="data detail-table">
                <tr><th>定期実行</th><td>{{ \App\Support\ScheduledTasks::menuLabel($taskKey) }}</td></tr>
                <tr><th>内容</th><td>{{ \App\Support\ScheduledTasks::get($taskKey)['description'] }}</td></tr>
            </table>

            <p class="text-muted">Queue に登録して、順番に実行します（画面を閉じても動きます）。</p>

            <div
                class="blog-switch-actions"
            >

                <button type="submit">@include('partials.button-icon', ['to' => 'blogos'])即時実行</button>

                {{-- キャンセル --}}
                <button
                    type="button"
                    class="btn-secondary"
                    data-modal-close
                >
                    キャンセル
                </button>

            </div>

        </form>

    </div>

</div>
