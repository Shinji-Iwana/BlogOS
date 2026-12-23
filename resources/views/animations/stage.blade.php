{{--
    見比べる画面のカードの中：縮めたトップページの見本（D-198）

    本番と同じ CSS・JavaScript・部品（状態のパネル・AI稼働状況・右パネルの枠・ポップアップの題名）で出す。中身は見本の値（DB のデータは使わない）。
    見比べる動きのほかは全て止める（html の data-anim-fixed）。アークリアクターは、何枚も並べて重くならないよう、止まった画像にする。
    html の data-stage：iframe の中でも、右パネルの中の画面（is-embedded）にしない（layouts/head・public/js/blogos.js）。
    受け取る値：$fixed（決まった設定）・$screen・$kind
--}}
@php
    $theme = app(\App\Services\ThemeService::class);
    $panels = [
        ['key' => 'stage', 'code' => 'SYNC', 'label' => '同期', 'state' => 'ok', 'value' => '同期済み', 'lines' => ['最後の同期：10分前'], 'url' => '#', 'link' => '同期履歴'],
        ['key' => 'stage', 'code' => 'SCHEDULE', 'label' => '定期実行', 'state' => 'ok', 'value' => 'すべて成功', 'lines' => ['次回：今夜 02:00'], 'url' => '#', 'link' => '定期実行履歴'],
        ['key' => 'stage', 'code' => 'WORDPRESS', 'label' => 'WordPress', 'state' => 'ok', 'value' => '最新', 'lines' => ['更新はありません'], 'url' => '#', 'link' => 'WordPress情報'],
        ['key' => 'stage', 'code' => 'CREDIT', 'label' => 'AIの残高', 'state' => 'ok', 'value' => '$100.00', 'lines' => ['今月の使用：$1.00'], 'url' => '#', 'link' => 'AIの費用と残高'],
        ['key' => 'stage', 'code' => 'LINK', 'label' => '内部リンク', 'state' => 'ok', 'value' => 'リンク切れ 0件', 'lines' => ['確認済み'], 'url' => '#', 'link' => '内部リンク'],
        ['key' => 'stage', 'code' => 'MATERIAL', 'label' => '教材・提携', 'state' => 'ok', 'value' => '提携中', 'lines' => ['終了の疑い：0件'], 'url' => '#', 'link' => '教材'],
    ];
    $crew = [
        'members' => array_map(fn () => ['running' => 0, 'waiting' => 0], \App\Services\Dashboard\AiCrewService::MEMBERS),
        'ai'      => 0,
        'lanes'   => \App\Services\Dashboard\AiCrewService::AI_LANES,
    ];
@endphp
<!DOCTYPE html>
<html lang="ja" data-stage data-anim-fixed='@json($fixed)'>
    <head>
        @section('title', '見本')
        @include('layouts.head')
        <style>
            html { scrollbar-width: none; }
            html::-webkit-scrollbar { display: none; }
            /* 何枚も並べて動かすため、重いぼかしは外す */
            .site-top, .site-header, .site-menu, .screen-drawer { backdrop-filter: none !important; -webkit-backdrop-filter: none !important; }
            .hud-reactor .reactor { position: relative; aspect-ratio: 1; }
            .hud-reactor .reactor::before, .hud-reactor .reactor::after { display: none; }
            /* 画像は、周りに広がる電子の輪まで入っているため、枠より大きく置く */
            .hud-reactor .reactor img { position: absolute; left: -35%; top: -35%; width: 170%; height: 170%; max-width: none; }
            .hud-reactor { will-change: transform, opacity; }
        </style>
    </head>
    <body class="theme-{{ $theme->current() }}" data-stage-list="{{ route('animations.stage', [$screen, $kind, 'list']) }}">

        <div class="site-top">
            <header class="site-header">
                <div class="site-header-left">
                    <a href="{{ route('home') }}" class="site-title">BlogOS</a>
                    <div class="site-welcome"><span class="site-welcome-label">WELCOME TO</span><button type="button" class="blog-switch-button">見本のブログ</button></div>
                </div>
            </header>
            <nav class="site-menu" aria-label="メニュー">
                <div class="site-menu-scroll">
                    @foreach (\App\Support\MenuItems::groups() as $group)
                        <details class="site-menu-group"><summary>@include('partials.menu-icon', ['menuIconKey' => $group['key']])<span class="site-menu-text"><span class="site-menu-code">{{ $group['code'] }}</span><span class="site-menu-label">{{ $group['label'] }}</span></span></summary></details>
                    @endforeach
                </div>
            </nav>
            <div class="site-clock" data-timezone="{{ config('blogos.display_timezone') }}">
                <span class="site-clock-label">SYSTEM TIME</span>
                <span class="site-clock-date"></span>
                <span class="site-clock-time"></span>
            </div>
        </div>

        <main class="site-main">
            <div class="hud-statusbar" data-state="normal">
                <span class="hud-statusbar-title">SYSTEM STATUS</span>
                <span class="hud-statusbar-state">ALL SYSTEMS NORMAL</span>
                <span class="hud-statusbar-counts">すべて正常</span>
            </div>
            <div class="hud-board">
                <div class="hud-core">
                    <div class="hud-panels hud-panels-left">
                        @foreach (array_slice($panels, 0, 3) as $panel)
                            @include('themes.ironman.components.status-panel', ['panel' => $panel])
                        @endforeach
                    </div>
                    {{-- ロード中の表示を見比べるときは、真ん中のアークリアクターを隠す（表示が見やすいように。D-201） --}}
                    <div class="hud-reactor" @if ($screen === 'loading') style="visibility: hidden" @endif>
                        <div class="reactor" data-state="normal" data-preview="1"><img alt="" src="{{ $theme->assetUrl('images/reactor-still.webp') }}"></div>
                    </div>
                    <div class="hud-panels hud-panels-right">
                        @foreach (array_slice($panels, 3) as $panel)
                            @include('themes.ironman.components.status-panel', ['panel' => $panel])
                        @endforeach
                    </div>
                </div>
                @include('themes.ironman.components.ai-crew', ['aiCrew' => $crew])
            </div>
        </main>

        @include('partials.screen-drawer')

        @if ($screen === 'modal')
            {{-- ポップアップの見本（テーマ切替と同じ形） --}}
            <div id="stage-modal" class="blog-switch-modal site-modal" data-modal-mode="switch">
                <div class="blog-switch-dialog">
                    @include('partials.modal-title', ['title' => 'テーマ切替'])
                    @foreach (config('themes.themes') as $name => $definition)
                        <div class="blog-switch-option theme-option">
                            <div class="theme-option-head">
                                <label><input type="radio" name="theme" value="{{ $name }}" @checked($name === $theme->current())> <strong>{{ $definition['label'] }}</strong></label>
                                @include('partials.tip', ['tip' => $definition['description']])
                            </div>
                        </div>
                    @endforeach
                    <div class="blog-switch-actions">
                        @include('partials.modal-submit', ['mode' => 'switch'])
                        <button type="button" class="btn-secondary">キャンセル</button>
                    </div>
                </div>
            </div>
        @endif

    </body>
</html>
