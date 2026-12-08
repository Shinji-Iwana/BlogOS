{{--
    トップページ（ironman テーマ。D-49-07）

    共通の画面（resources/views/dashboard/index.blade.php）の代わりに使う。データは共通と同じ（DashboardController）。
    ・上：SYSTEM STATUS の帯（全体の状態・要対応と注意の数。選択中のブログはヘッダーに出ている）
    ・中：アークリアクター（全体の状態の色。AI の実行中は HUD の円が速く回る。D-76）と、左右に3つずつ状態のパネル。
      アークリアクターの色・動きと SYSTEM STATUS の帯は、開いている間も 10秒ごとに切り替える（js/script.js。下のパネルの中身は、読み込み直したとき）
      パソコンの幅では、アークリアクターから、マウスを乗せているパネル（状態のパネル・入口のパネル）へ線を出す（js/dashboard/connectors.js。D-73-03）
    ・一番上：その場限りの表示（共通の dashboard/notices。操作の結果・入力の誤りなど。要対応・注意のお知らせは、お知らせの画面に移した。D-74）
    ・中の下：AI の稼働状況（役ごとのパネル。動いている役へ、アークリアクターから線を引く。js/dashboard/crew.js。D-164-03）
    ・下：種類ごとの入口のパネル
--}}

@extends('layouts.app')

@section('content')

    @if ($blogs->isEmpty())

        {{-- ブログが1件もない場合は、アークリアクターと、ブログ登録への誘導だけ --}}
        @include('themes.ironman.components.reactor', ['reactorState' => 'normal'])
        @include('dashboard.content')

    @else

        @php
            $stateLabels = ['normal' => 'ALL SYSTEMS NORMAL', 'warning' => 'CAUTION', 'critical' => 'ALERT'];
        @endphp

        {{-- その場限りの表示（操作の結果・入力の誤り・ブログを選んでいないときの案内。同期は状態のパネルに出すため除く）。
             要対応・注意のお知らせは、お知らせの画面に移した（D-74） --}}
        <div class="hud-messages">
            @include('dashboard.notices', ['withSync' => false])
        </div>

        {{-- SYSTEM STATUS の帯 --}}
        <div class="hud-statusbar" data-state="{{ $systemState }}">
            <span class="hud-statusbar-title">SYSTEM STATUS</span>
            <span class="hud-statusbar-state">{{ $stateLabels[$systemState] }}</span>
            <span class="hud-statusbar-counts">
                @if ($statusCounts['error'] === 0 && $statusCounts['warn'] === 0)
                    すべて正常
                @else
                    @if ($statusCounts['error'] > 0)<span class="text-error">要対応 {{ $statusCounts['error'] }}</span>@endif
                    @if ($statusCounts['warn'] > 0)<span class="text-warn">注意 {{ $statusCounts['warn'] }}</span>@endif
                @endif
            </span>
        </div>

        {{-- アークリアクター・状態のパネル・お知らせ・入口のパネルをまとめる枠（アークリアクターから全てのパネルへ線を引くため。D-73-03） --}}
        <div class="hud-board">
        {{-- アークリアクターから各パネルへの線（js/dashboard/connectors.js が描く。パネルにマウスを乗せている間だけ出す） --}}
        <svg class="hud-connectors" aria-hidden="true"></svg>
        {{-- アークリアクターから、動いている AI の役のパネルへの線（js/dashboard/crew.js が描く。connectors.js は最初の svg に描くため、後ろに置く） --}}
        <svg class="hud-connectors hud-crew-connectors" aria-hidden="true"></svg>

        {{-- アークリアクターと、左右の状態のパネル --}}
        <div class="hud-core">
            <div class="hud-panels hud-panels-left">
                @foreach (array_slice($statusPanels, 0, 3) as $panel)
                    @include('themes.ironman.components.status-panel', ['panel' => $panel])
                @endforeach
            </div>

            <div class="hud-reactor">
                @include('themes.ironman.components.reactor', ['reactorState' => $systemState, 'reactorBusy' => $systemBusy, 'reactorStatusUrl' => route('api.reactor.status')])
            </div>

            <div class="hud-panels hud-panels-right">
                @foreach (array_slice($statusPanels, 3) as $panel)
                    @include('themes.ironman.components.status-panel', ['panel' => $panel])
                @endforeach
            </div>
        </div>

        {{-- AI の稼働状況（D-164-03） --}}
        @include('themes.ironman.components.ai-crew', ['aiCrew' => $aiCrew])

        {{-- 種類ごとの入口 --}}
        <div class="hud-links">
            @foreach ($linkGroups as $group)
                <section class="hud-panel hud-link-panel">
                    <header class="hud-panel-head">
                        <span class="hud-panel-code">{{ $group['code'] }}</span>
                        <span class="hud-panel-label">{{ $group['label'] }}</span>
                    </header>
                    <ul>
                        @foreach ($group['links'] as $link)
                            <li><a href="{{ $link['url'] }}">{{ $link['label'] }}</a></li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
        </div>


        @if ($syncStatus)
            @include('partials.sync-poll')
        @endif

        <script src="{{ app(\App\Services\ThemeService::class)->assetUrl('js/dashboard/connectors.js') }}" defer></script>
        <script src="{{ app(\App\Services\ThemeService::class)->assetUrl('js/dashboard/crew.js') }}" defer></script>

        {{-- 未確認のお知らせのポップアップ（D-74） --}}
        @include('notices.popup')
        {{-- パネルの枠を流れる電気は、全画面共通の js/script.js（startPanelFlow） --}}

    @endif

@endsection
