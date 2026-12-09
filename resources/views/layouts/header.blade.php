{{-- ==============================================================
     BlogOS共通ヘッダー
     --------------------------------------------------------------
     BlogOSのトップページ・各種一覧・詳細ページなど、
     layouts.appを利用するすべてのページで共通表示する。

     ヘッダーには、

     ・左端：BlogOS（設定は、メニューバーの「管理」にある。D-60・D-167-01）・「WELCOME TO」と現在選択中のブログ名ボタン
     ・右端：マイク（音声の操作）・ログアウト

     を表示する。

     現在選択中のブログ名ボタンを押すと、
     ブログ切替ポップアップを表示する。
     ============================================================== --}}

{{-- ヘッダーとメニューバーをまとめる枠（テーマで、スクロールしても上に残すときに使う。D-56） --}}
<div class="site-top">

<header
    class="site-header"
>

    {{-- ==========================================================
         ヘッダー左側
         ----------------------------------------------------------
         BlogOSのタイトルと、その右に「WELCOME TO」＋現在選択中のブログ名ボタンを表示する（設定は、トップページの「管理」の入口に移した。D-60。入口は、今はメニューバーの「管理」。D-167-01）。
         ========================================================== --}}

    <div
        class="site-header-left"
    >

        {{-- BlogOSタイトル --}}
        <a
            href="{{ route('home') }}"
            class="site-title"
        >
            BlogOS
        </a>

        {{-- 選択中のブログ名ボタン（「WELCOME TO」を添えて、BlogOS の右に置く）。
             選択中のブログがない場合も、切り替えられるようボタンを表示する --}}
        @if ($blogs->isNotEmpty())

            <div class="site-welcome">
                <span class="site-welcome-label">WELCOME TO</span>
                <button
                    type="button"
                    id="blog-switch-open"
                    class="blog-switch-button"
                >
                    {{ $selectedBlog?->display_name ?? '（ブログを選択）' }}
                </button>
            </div>

        @endif

    </div>


    {{-- ==========================================================
         ヘッダー右側
         ----------------------------------------------------------
         お知らせ・マイクと、ログアウトのアイコンを置く（ブログ名ボタンは左側に移した）。
         ========================================================== --}}

    <div class="site-header-right">

        {{-- お知らせ（ベル。押すとお知らせの画面を開く。トップページでは、横の画面のパネルに開く。D-74）。
             右上の数は、変動も解消もしていない、未確認のお知らせの数（AppServiceProvider の View Composer が渡す） --}}
        <span class="notice-wrap" @if (request()->routeIs('home')) data-drawer-links @endif>
            <a
                href="{{ route('notices.index') }}"
                class="notice-button"
                title="お知らせ{{ $noticeCount > 0 ? '（未確認 ' . $noticeCount . '件）' : '' }}"
                aria-label="お知らせ{{ $noticeCount > 0 ? '（未確認 ' . $noticeCount . '件）' : '' }}"
            >
                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/>
                    <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>
                </svg>
            </a>
            @if ($noticeCount > 0)
                <span class="notice-badge" aria-hidden="true">{{ $noticeCount > 99 ? '99+' : $noticeCount }}</span>
            @endif
        </span>

        {{-- 音声の操作（マイク。押して話し、もう一度押すか少し黙ると送る。D-58）。有効にしているときだけ --}}
        @if (app(\App\Services\Voice\VoiceSettings::class)->available())
            <button
                type="button"
                id="voice-button"
                class="voice-button"
                title="話しかける（音声の操作）"
                aria-label="話しかける（音声の操作）"
                data-turn-url="{{ route('voice.turn') }}"
                data-reset-url="{{ route('voice.reset') }}"
                data-max-seconds="{{ (int) config('blogos.voice.max_seconds') }}"
                data-mode="{{ app(\App\Services\Voice\VoiceSettings::class)->mode() }}"
                data-session-url="{{ route('voice.realtime.session') }}"
                data-tool-url="{{ route('voice.realtime.tool') }}"
                data-usage-url="{{ route('voice.realtime.usage') }}"
                data-home-url="{{ route('home') }}"
            >
                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="9" y="3" width="6" height="11" rx="3"/>
                    <path d="M5 11a7 7 0 0 0 14 0"/>
                    <path d="M12 18v3"/>
                </svg>
            </button>
        @endif

        {{-- ログアウト（電源のアイコン。押すとログアウトし、ログイン画面に戻る） --}}
        <form method="POST" action="{{ route('logout') }}" class="logout-form">
            @csrf
            <button type="submit" class="logout-button" title="ログアウト" aria-label="ログアウト">
                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 3v9"/>
                    <path d="M6.3 6.8a8 8 0 1 0 11.4 0"/>
                </svg>
            </button>
        </form>

    </div>

</header>


{{-- ==============================================================
     メニューバー（D-56）
     --------------------------------------------------------------
     どの画面からでも開けるよう、ヘッダーの下に出す。項目は App\Support\MenuItems
     （記事・AI・収益・画像・分析・管理・履歴・設定・情報。前の6つは以前のトップページの入口のパネル。D-167-01）。
     種類（英字の札と名前）を押すと、項目が開く（details。public/js/blogos.js が、外を押したら閉じる。
     同じ種類の中の下の階層は、1つだけ開く。D-167-03）。
     種類の並びは、画面の幅に収まらないときは横にスクロールする（.site-menu-scroll。D-167-02）。開いた項目は切れないよう、
     画面に対して置き（position: fixed）、blogos.js がメニューバーの下・押した種類の左に合わせる（D-168-03）。
     ============================================================== --}}

<nav class="site-menu" aria-label="メニュー" @if (request()->routeIs('home')) data-drawer-links @endif>
    <div class="site-menu-scroll">
    @foreach (\App\Support\MenuItems::groups(($selectedBlog ?? null) !== null) as $group)
        <details class="site-menu-group">
            <summary>
                <span class="site-menu-code">{{ $group['code'] }}</span>
                <span class="site-menu-label">{{ $group['label'] }}</span>
            </summary>
            <ul class="site-menu-links">
                @foreach ($group['links'] as $link)
                    @if ($link['children'] !== [])
                        {{-- 下の階層：押すと横に開く（スマホは下に開く） --}}
                        <li class="site-menu-sub">
                            <details>
                                <summary>{{ $link['label'] }}</summary>
                                <ul class="site-menu-links site-menu-sublinks">
                                    @foreach ($link['children'] as $child)
                                        @if ($child['post'])
                                            {{-- 押すと確認してから、その処理を送る（例：即時実行。D-63-09） --}}
                                            <li><a href="#" data-menu-post="{{ $child['post'] }}" data-menu-confirm="{{ $child['confirm'] }}">{{ $child['label'] }}</a></li>
                                        @else
                                            <li><a href="{{ $child['url'] }}" @if ($child['modal']) data-modal-open="{{ $child['modal'] }}" @endif>{{ $child['label'] }}</a></li>
                                        @endif
                                    @endforeach
                                </ul>
                            </details>
                        </li>
                    @else
                        <li><a href="{{ $link['url'] }}" @if ($link['modal']) data-modal-open="{{ $link['modal'] }}" @endif>{{ $link['label'] }}</a></li>
                    @endif
                @endforeach
            </ul>
        </details>
    @endforeach
    </div>
</nav>

{{-- 今の日時（日本時間）。ヘッダーとメニューバーの右に、2つの行にまたがって置く（3行：札・日付と曜日・時刻）。
     ironman テーマで表示し、テーマの JavaScript が1秒ごとに進める。blank では出さない --}}
@php
    $clockNow = now(config('blogos.display_timezone'));
@endphp
<div class="site-clock" data-timezone="{{ config('blogos.display_timezone') }}" role="timer" aria-label="今の日時（日本時間）">
    <span class="site-clock-label">SYSTEM TIME</span>
    <span class="site-clock-date">{{ $clockNow->format('Y-m-d') }} {{ strtoupper($clockNow->format('D')) }}</span>
    <span class="site-clock-time">{{ $clockNow->format('H:i:s') }}</span>
</div>

</div>


{{-- ==============================================================
     ブログ切替ポップアップ
     --------------------------------------------------------------
     現在のブログ名ボタンを押した場合に表示する。

     表示内容：

     ・ブログ名
     ・home
     ・選択用radio
     ・切替ボタン
     ・キャンセルボタン

     現在選択中のブログは初期状態で選択済みにする。
     ============================================================== --}}

@if ($blogs->isNotEmpty())

    <div
        id="blog-switch-modal"
        class="blog-switch-modal"
        data-modal-mode="switch"
    >

        {{-- ======================================================
             ポップアップ本体
             ====================================================== --}}

        <div
            class="blog-switch-dialog"
        >

            @include('partials.modal-title', ['title' => 'ブログ切替'])


            {{-- ==================================================
                 ブログ一覧
                 ================================================== --}}

            <form
                method="POST"
                action="{{ route('blog-switch') }}"
            >

                @csrf

                @foreach ($blogs as $blog)

                    <label
                        class="blog-switch-option"
                    >

                        <input
                            type="radio"
                            name="blog_id"
                            value="{{ $blog->id }}"
                            @if ($selectedBlog && $selectedBlog->id === $blog->id)
                                checked
                            @endif
                        >

                        <strong>
                            {{ $blog->display_name }}
                        </strong>

                        <br>

                        <span>
                            {{ $blog->home }}
                        </span>

                    </label>

                @endforeach


                {{-- ==================================================
                     ポップアップ操作ボタン
                     ================================================== --}}

                <div
                    class="blog-switch-actions"
                >

                    {{-- ブログ切替（ボタンの名前はモードで決める。D-100-02） --}}
                    @include('partials.modal-submit', ['mode' => 'switch'])

                    {{-- キャンセル --}}
                    <button
                        type="button"
                        id="blog-switch-cancel"
                        class="btn-secondary"
                    >
                        キャンセル
                    </button>

                </div>

            </form>

        </div>

    </div>

@endif


{{-- ==============================================================
     テーマ切替ポップアップ（D-57）
     --------------------------------------------------------------
     メニューの「画面のテーマ」を押した場合に表示する。
     data-modal-open="theme-switch-modal" を付けた要素で開く。ブログ切替ポップアップと同じ形。

     表示内容：テーマの名前（説明は「?」）、選択用radio（使用中のテーマを選択済み）、ironman の欄の中のアニメーションの設定、切替ボタン、キャンセルボタン。
     切り替えた後は、開いていた画面に戻る。アニメーションの設定は、ironman を選んで「切替」を押したときに保存する（D-73-02）。
     ============================================================== --}}

{{-- 1行の @php(...) と @php … @endphp を同じ画面に混ぜると、Blade が読み違えるため、ブロックで書く --}}
@php
    $headerThemes = app(\App\Services\ThemeService::class);
@endphp

<div
    id="theme-switch-modal"
    class="blog-switch-modal site-modal theme-switch-modal"
    data-modal-mode="switch"
>

    <div
        class="blog-switch-dialog"
    >

        @include('partials.modal-title', ['title' => 'テーマ切替'])

        <form
            method="POST"
            action="{{ route('settings.theme.update') }}"
        >

            @csrf
            @method('PUT')

            @foreach ($headerThemes->available() as $key => $theme)

                {{-- テーマの選択欄。説明はテーマ名の「?」に出す。ironman の欄には、アニメーションの設定を入れる（D-73-02） --}}
                <div
                    class="blog-switch-option theme-option"
                >

                    <div class="theme-option-head">
                        <label>
                            <input
                                type="radio"
                                name="theme"
                                value="{{ $key }}"
                                @checked($key === $headerThemes->current())
                            >
                            <strong>
                                {{ $theme['label'] }}
                            </strong>
                            @if (($theme['status'] ?? '') === 'wip')（制作中）@endif
                        </label>
                        @include('partials.tip', ['tip' => $theme['description']])
                    </div>

                    @if ($key === 'ironman')
                        @include('themes.ironman.components.animation-settings')
                    @endif

                </div>

            @endforeach

            <div
                class="blog-switch-actions"
            >

                {{-- テーマ切替（ボタンの名前はモードで決める。D-100-02） --}}
                @include('partials.modal-submit', ['mode' => 'switch'])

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


{{-- ==============================================================
     音声操作ポップアップ（D-61）
     --------------------------------------------------------------
     メニューの「設定 → OpenAI → 音声操作」を押した場合に表示する。中身は voice/settings-modal。
     ============================================================== --}}

@include('voice.settings-modal')


{{-- ==============================================================
     残高・課金の登録ポップアップ（D-62）
     --------------------------------------------------------------
     メニューの「設定 → OpenAI → OpenAIの画面で見た残高を登録」「課金額を登録」を押した場合に表示する。中身は ai/credits/modals。
     ============================================================== --}}

@include('ai.credits.modals')


{{-- ==============================================================
     Google連携のポップアップ（D-63-19）
     --------------------------------------------------------------
     メニューの「設定 → Google → アカウント」「Google Analytics 4」「Search Console」「AdSense」を押した場合に表示する。
     中身は google/modals。
     ============================================================== --}}

@include('google.modals')


{{-- ==============================================================
     アフィリエイト提携先の登録ポップアップ（D-63-20）
     --------------------------------------------------------------
     アフィリエイト提携先一覧の新規（＋）のアイコンを押した場合に表示する（メニューの「設定 → アフィリエイト提携先を登録」は、2026-12-09 に外した。D-165-01）。中身は materials/programs/modal。
     ============================================================== --}}

@include('materials.programs.modal')


{{-- ==============================================================
     ブログの登録ポップアップ（D-63-21）
     --------------------------------------------------------------
     メニューの「設定 → ブログを登録」を押した場合に表示する。中身は blogs/create-modal。
     ============================================================== --}}

@include('blogs.create-modal')


{{-- ==============================================================
     認証情報のポップアップ（D-63-22）
     --------------------------------------------------------------
     メニューの「設定 → ブログ → 認証情報」を押した場合に表示する。中身は blogs/credentials/modal。
     ============================================================== --}}

@include('blogs.credentials.modal')


{{-- ==============================================================
     定期実行の設定のポップアップ（D-63）
     --------------------------------------------------------------
     メニューの「定期実行 → WordPressとの同期」などを押した場合に表示する（App\Support\ScheduledTasks::MENU の定期実行ごとに1つ）。
     中身は scheduled-tasks/modal。
     ============================================================== --}}

@php
    // 各ポップアップの「次の実行」「前回」のため、設定と、定期実行ごとの最後の実行の記録をまとめて読む（D-63-06）
    $scheduleSettingsAll = app(\App\Services\Schedule\ScheduledTaskService::class)->settings();
    $scheduleLastRuns = \App\Models\ScheduledTaskRun::whereIn('id', \App\Models\ScheduledTaskRun::whereIn('task_key', \App\Support\ScheduledTasks::MENU)->groupBy('task_key')->selectRaw('MAX(id)'))
        ->get()->keyBy('task_key');
@endphp
@foreach (\App\Support\ScheduledTasks::MENU as $scheduledKey)
    {{-- 記事の再評価は、専用のポップアップ（ScheduledTasks の modal_view。D-64） --}}
    @include(\App\Support\ScheduledTasks::get($scheduledKey)['modal_view'] ?? 'scheduled-tasks.modal', [
        'taskKey'          => $scheduledKey,
        'modalId'          => \App\Support\ScheduledTasks::modalId($scheduledKey),
        // 題名に「（定期実行）」を付けない。定期実行であることは、題名の左のアイコンで示す（D-103-01）
        'title'            => \App\Support\ScheduledTasks::menuLabel($scheduledKey),
        'scheduleSettings' => $scheduleSettingsAll,
        'lastRun'          => $scheduleLastRuns->get($scheduledKey),
    ])
@endforeach


{{-- ==============================================================
     ブログ切替ポップアップ制御JavaScript
     --------------------------------------------------------------
     ・ブログ名ボタン押下 → ポップアップ表示
     ・キャンセル押下 → ポップアップ非表示
     ・背景クリック → ポップアップ非表示

     「切替」ボタンについてはformを通常POSTするため、
     JavaScriptによるDB更新は行わない。
     ============================================================== --}}

<script>
    document.addEventListener('DOMContentLoaded', function () {

        // ブログ切替ポップアップを開くためのボタン。
        const openButton = document.getElementById('blog-switch-open');

        // ブログ切替ポップアップ本体。
        const modal = document.getElementById('blog-switch-modal');

        // キャンセルボタン。
        const cancelButton = document.getElementById('blog-switch-cancel');


        // 必要な要素が存在しない場合は何もしない。
        if (!openButton || !modal || !cancelButton) {
            return;
        }


        // ==========================================================
        // ブログ名ボタン押下
        // ==========================================================

        openButton.addEventListener('click', function () {
            modal.style.display = 'block';
        });


        // ==========================================================
        // キャンセルボタン押下
        // ==========================================================

        cancelButton.addEventListener('click', function () {
            modal.style.display = 'none';
        });


        // ==========================================================
        // ポップアップ背景部分のクリック
        // ----------------------------------------------------------
        // ポップアップ本体以外をクリックした場合も閉じる。
        // DBの選択状態は一切変更しない。
        // ==========================================================

        modal.addEventListener('click', function (event) {
            if (event.target === modal) {
                modal.style.display = 'none';
            }
        });

    });
</script>


{{-- ==============================================================
     音声の操作の会話の欄（D-58）
     --------------------------------------------------------------
     聞き取った文字と返事を出す（聞き違いをすぐ確かめられるように）。public/js/voice.js が表示・更新する。
     ============================================================== --}}

@if (app(\App\Services\Voice\VoiceSettings::class)->available())
    <div id="voice-panel" class="voice-panel" hidden>
        <div class="voice-panel-head">
            <span class="voice-panel-title">JARVIS</span>
            <span class="voice-panel-state" id="voice-state"></span>
            <button type="button" class="voice-panel-close btn-secondary" id="voice-close" title="閉じる" aria-label="閉じる">×</button>
        </div>
        <p class="voice-line voice-line-user" id="voice-transcript" hidden></p>
        <p class="voice-line voice-line-reply" id="voice-reply" hidden></p>
        <p class="voice-panel-note text-muted">返事は AI が作った音声です</p>
    </div>
@endif


{{-- ==============================================================
     画面のパネル（D-59）
     --------------------------------------------------------------
     トップページのリンク・メニューと、声で開く画面を、画面を移らずに、横から出るパネルの中に表示する
     （画面を移ると、声の会話が切れるため。アークリアクターも見えたままにする）。
     パネルの中の画面は、ヘッダーとメニューを出さない（layouts/head の is-embedded）。
     「全画面で開く」で、パネルの中の画面を、ふつうの画面として開く。public/js/blogos.js が開く・閉じる。
     ============================================================== --}}

<aside id="screen-drawer" class="screen-drawer" aria-label="画面のパネル" aria-hidden="true">
    {{-- 見出しの行とパンくずリストを、ヘッダー（BlogOS とメニューバー）と同じく、ひとまとまりに見せる（D-75） --}}
    <div class="screen-drawer-top">
        <div class="screen-drawer-head">
            {{-- 声の操作の状態（聞いている・考えている・話している）。狭い画面で、アークリアクターの代わりに光る --}}
            <span class="screen-drawer-signal" aria-hidden="true"></span>
            <span class="screen-drawer-code">SCREEN</span>
            <span class="screen-drawer-title" id="screen-drawer-title"></span>
            {{-- パネルの中の画面だけを読み込み直す（ブラウザの再読み込みは、トップページを開き直してパネルが消えるため。D-112-01） --}}
            <button type="button" class="btn-secondary screen-drawer-reload" id="screen-drawer-reload" title="再読み込み" aria-label="再読み込み">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12a8 8 0 1 1-2.34-5.66"/><path d="M20 4v5h-5"/></svg>{{-- 幅のない文字で1行の高さを持たせ、文字で決まる閉じる（×）と高さをそろえる --}}<span aria-hidden="true">&#8203;</span>
            </button>
            {{-- 全画面で開く：パネルの中の画面を、ふつうの画面として開くリンク。再読み込みと同じ形のアイコン（四隅に向く矢印。D-159-02） --}}
            <a href="#" class="btn-secondary panel-icon-button panel-icon-link screen-drawer-full" id="screen-drawer-full" title="全画面で開く" aria-label="全画面で開く">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 9V4h5"/><path d="M4 4l6 6"/><path d="M20 9V4h-5"/><path d="M20 4l-6 6"/><path d="M4 15v5h5"/><path d="M4 20l6-6"/><path d="M20 15v5h-5"/><path d="M20 20l-6-6"/></svg><span aria-hidden="true">&#8203;</span>
            </a>
            <button type="button" class="btn-secondary screen-drawer-close" id="screen-drawer-close" title="閉じる" aria-label="閉じる">×</button>
        </div>
        {{-- パンくずリスト（パネルの中で開いた画面の順番。前の画面の名前を押すと戻る。最初の画面から出す。D-75） --}}
        <nav class="screen-drawer-crumbs" id="screen-drawer-crumbs" aria-label="パネルの中で開いた画面" hidden></nav>
    </div>
    <iframe class="screen-drawer-frame" id="screen-drawer-frame" title="画面"></iframe>
</aside>


{{-- ==============================================================
     ポップアップを開く・閉じる JavaScript（テーマ切替・音声操作など。D-57・D-61）
     --------------------------------------------------------------
     ・data-modal-open="ポップアップのid" を付けた要素を押す → そのポップアップを表示（リンクの移動はしない）
     ・data-modal-close を付けたボタン、背景、Esc → 閉じる（class="site-modal" のポップアップ）
     ・data-modal-autoopen を付けたポップアップ → 画面を開いたときに表示（入力の誤りで戻ったとき）
     ・開く要素に data-modal-mode="create|edit|switch|info" を付けると、そのモードで開く（題名の左のアイコンと、送るボタンの名前が変わる。D-100-03）
     ============================================================== --}}

<script>
    document.addEventListener('DOMContentLoaded', function () {

        const close = (modal) => { modal.style.display = 'none'; };

        // ポップアップのモード（D-100）：アイコンは CSS（data-modal-mode）が切り替え、送るボタンの名前はここで書き換える。
        // 名前は App\Support\ModalMode::SUBMIT_LABELS（情報のモードは、送るボタンを隠す）。モードの一覧も ModalMode から（削除。D-120-01）
        const modalModes = @json(\App\Support\ModalMode::ALL);
        const submitLabels = @json(\App\Support\ModalMode::SUBMIT_LABELS);
        const setModalMode = function (modal, mode) {
            if (! modalModes.includes(mode)) {
                return;
            }
            modal.dataset.modalMode = mode;
            modal.querySelectorAll('[data-modal-submit]').forEach(function (button) {
                button.hidden = ! submitLabels[mode];
                // 名前だけを書き換え、左のアイコン（D-121-01）は残す
                const label = button.querySelector('[data-modal-submit-label]') || button;
                label.textContent = submitLabels[mode] || '';
            });
        };
        // ほかの画面の JavaScript からも、モードを変えて開けるようにする
        window.blogosSetModalMode = setModalMode;

        // 共通の削除のポップアップ（partials/delete-modal。D-125-01）：「内容を確認しました」が入っていて、
        // 入力した ID が合っている（前後の空白は無視）ときだけ、送るボタンを押せる。サーバーでも同じことを確かめる
        document.querySelectorAll('form[data-delete-confirm]').forEach(function (form) {
            const check = form.querySelector('[data-delete-confirm-check]');
            const input = form.querySelector('[data-delete-confirm-input]');
            const submit = form.querySelector('[data-modal-submit]');
            if (! check || ! submit) {
                return;
            }
            const update = function () {
                submit.disabled = ! (check.checked && (! input || input.value.trim() === input.dataset.expected));
            };
            check.addEventListener('change', update);
            if (input) {
                input.addEventListener('input', update);
            }
            update();
        });

        // モデルで選べない推論の深さ（gpt-6-astra の none など）を、選べないようにする（全画面で共通。D-105-02）。
        // select[data-model="名前"] と、同じフォームの select[data-effort="名前"] を組にする（選択肢は partials/ai-model-options・ai-effort-options）
        document.querySelectorAll('select[data-model]').forEach(function (model) {
            const effort = (model.form || document).querySelector('select[data-effort="' + model.dataset.model + '"]');
            if (! effort) {
                return;
            }
            const sync = function () {
                const allowed = (model.selectedOptions[0]?.dataset.efforts || '').split(',');
                [...effort.options].forEach((option) => { option.disabled = ! allowed.includes(option.value); });
                if (effort.selectedOptions[0]?.disabled) {
                    effort.value = allowed.includes('medium') ? 'medium' : allowed[0];
                }
            };
            model.addEventListener('change', sync);
            sync();
        });

        // 有効のチェックで、その設定を押せる・押せないにする（D-103-03・D-103-04）。
        // data-enable-switch="名前" のチェックを外すと、data-enabled-by="名前" の部分の入力欄を押せなくし、薄く出す。
        // 押せない部分の中にあるチェック（例：記事の再評価の「診断の後の編集案の作成」）は、外したのと同じに扱い、その下も押せなくする（並びの順に決める）。
        // 押せなくした欄も値は残し、送るときに押せる状態に戻して送る（押せない欄は送られず、保存の確認で誤りになるため）
        // 初めから押せない欄（例：音声操作の、まだ使えない方式）は、有効が ON でも押せないままにし、送るときも戻さない（D-107）
        const enableFields = 'input:not([type=hidden]), select, textarea';
        const switchableFields = (area) => Array.from(area.querySelectorAll(enableFields)).filter((field) => field.dataset.alwaysDisabled !== '1');
        const syncEnableSwitches = function (form) {
            form.querySelectorAll('[data-enable-switch]').forEach(function (enableSwitch) {
                const on = enableSwitch.checked && ! enableSwitch.disabled;
                form.querySelectorAll('[data-enabled-by="' + enableSwitch.dataset.enableSwitch + '"]').forEach(function (area) {
                    area.classList.toggle('is-switched-off', ! on);
                    switchableFields(area).forEach((field) => { field.disabled = ! on; });
                });
            });
        };
        document.querySelectorAll('form').forEach(function (form) {
            if (! form.querySelector('[data-enable-switch]')) {
                return;
            }
            form.querySelectorAll('[data-enabled-by] input:disabled, [data-enabled-by] select:disabled, [data-enabled-by] textarea:disabled').forEach((field) => { field.dataset.alwaysDisabled = '1'; });
            form.querySelectorAll('[data-enable-switch]').forEach((enableSwitch) => enableSwitch.addEventListener('change', () => syncEnableSwitches(form)));
            form.addEventListener('submit', function () {
                form.querySelectorAll('[data-enabled-by]').forEach((area) => switchableFields(area).forEach((field) => { field.disabled = false; }));
            });
            syncEnableSwitches(form);
        });

        document.querySelectorAll('[data-modal-open]').forEach(function (opener) {
            opener.addEventListener('click', function (event) {
                const modal = document.getElementById(opener.dataset.modalOpen);
                if (!modal) {
                    return;
                }
                event.preventDefault();
                // メニューから開いた場合は、メニューを閉じる（下の階層も）
                const menu = opener.closest('.site-menu-group');
                if (menu) {
                    menu.querySelectorAll('details').forEach((details) => { details.open = false; });
                    menu.open = false;
                }
                // 日時の欄に、開いた時刻を入れる（data-default-now="時間帯"。例：残高の登録。D-62）
                modal.querySelectorAll('input[data-default-now]').forEach(function (input) {
                    const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', {
                        timeZone: input.dataset.defaultNow, hourCycle: 'h23',
                        year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit',
                    }).formatToParts(new Date()).map((part) => [part.type, part.value]));
                    input.value = parts.year + '-' + parts.month + '-' + parts.day + 'T' + parts.hour + ':' + parts.minute;
                });
                // 開く要素がモードを決めているときは、そのモードにする（D-100-03）
                if (opener.dataset.modalMode) {
                    setModalMode(modal, opener.dataset.modalMode);
                }
                modal.style.display = 'block';
            });
        });

        // メニューの、処理を送る項目（例：即時実行。D-63-09）：確認してから送り、開いていた画面に戻る
        document.querySelectorAll('[data-menu-post]').forEach(function (item) {
            item.addEventListener('click', function (event) {
                event.preventDefault();
                const menu = item.closest('.site-menu-group');
                if (menu) {
                    menu.querySelectorAll('details').forEach((details) => { details.open = false; });
                    menu.open = false;
                }
                if (item.dataset.menuConfirm && ! window.confirm(item.dataset.menuConfirm)) {
                    return;
                }
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = item.dataset.menuPost;
                const token = document.createElement('input');
                token.type = 'hidden';
                token.name = '_token';
                token.value = document.querySelector('meta[name="csrf-token"]').content;
                form.appendChild(token);
                document.body.appendChild(form);
                form.submit();
            });
        });

        document.querySelectorAll('.site-modal[data-modal-autoopen]').forEach(function (modal) {
            modal.style.display = 'block';
        });

        document.querySelectorAll('.site-modal').forEach(function (modal) {
            modal.querySelectorAll('[data-modal-close]').forEach((button) => button.addEventListener('click', () => close(modal)));
            modal.addEventListener('click', (event) => { if (event.target === modal) { close(modal); } });
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                document.querySelectorAll('.site-modal').forEach(close);
            }
        });

    });
</script>
