{{--
    トップページ（ironman テーマ。D-49-07）

    共通の画面（resources/views/dashboard/index.blade.php）の代わりに使う。データは共通と同じ（DashboardController）。
    ・一番上：その場限りの表示（共通の dashboard/notices。操作の結果・入力の誤りなど。要対応・注意のお知らせは、お知らせの画面に移した。D-74）
    ・パネルの並び（D-206-01。パソコンの幅 1280px 以上。並べる位置は css/components/dashboard-panels.css）：
      ・真ん中：アークリアクター（全体の状態の色。AI の実行中は HUD の円が速く回る。D-76）と、その周りに等間隔に AI の稼働状況の役のパネル
        （D-164-03。上下の3つずつは横長にし、アークリアクターの外の輪にかかる部分を削る）。下に定期実行
      ・左：記事ステータス・SEOスコア・教材・提携、右：アクセス解析・収益サマリー・AI の残高・DB の使用率
      ・狭い幅では、アークリアクターと左右の列の下に、AI の稼働状況を横に並べ、その下に定期実行
    ・SYSTEM STATUS の帯と、AI の稼働状況の見出しの帯は出さない（全体の状態は、アークリアクターの色で分かるため。D-206-01）
    ・アークリアクターの色・動きは、開いている間も 10秒ごとに切り替える（js/script.js。パネルの中身は、読み込み直したとき。
      ただし AI の稼働状況と定期実行のパネルは、同じ読み直しで切り替える。js/dashboard/crew.js・schedule.js。D-211-01）
    ・パソコンの幅では、アークリアクターから全てのパネルへ薄い線を引き、マウスを乗せているパネルと動いている役のパネルの線を明るくして電気を流す
      （js/dashboard/connectors.js・crew.js。D-73-03・D-206-01）
    ・種類ごとの入口のパネルは、ヘッダーのメニューバーに移した（記事・AI・収益・画像・分析・管理。D-167-01）
    ・ワイドモニターの幅（2000px 以上）では、盤を PC の幅（1376px）のまま真ん中に置き、左右の余白に詳細のパネルを出す（D-208-01）。
      左：カテゴリ別・検索での結果、右：流入元と人気の記事・収益の推移。もとのパネル（記事ステータス・SEOスコア・アクセス解析・収益サマリー）と線でつなぎ、
      詳細のパネルにマウスを乗せている間は、もとのパネルも乗せたときと同じにする（js/dashboard/details.js・connectors.js。D-208-05）。それより狭い幅では出さない
--}}

@extends('layouts.app')

@section('content')

    @if ($blogs->isEmpty())

        {{-- ブログが1件もない場合は、アークリアクターと、ブログ登録への誘導だけ --}}
        @include('themes.ironman.components.reactor', ['reactorState' => 'normal'])
        @include('dashboard.content')

    @else

        @php
            // 状態のパネル（DashboardStatusService::panels）を key で引く。数字のパネルのデータ（DashboardOverviewService。ブログを選んでいなければ null）
            $panels = collect($statusPanels)->keyBy('key')->all();
            $overview ??= null;
        @endphp

        {{-- その場限りの表示（操作の結果・入力の誤り・ブログを選んでいないときの案内。同期は状態のパネルに出すため除く）。
             要対応・注意のお知らせは、お知らせの画面に移した（D-74） --}}
        <div class="hud-messages">
            @include('dashboard.notices', ['withSync' => false])
        </div>

        {{-- アークリアクター・状態のパネル・AI の稼働状況をまとめる枠（アークリアクターから全てのパネルへ線を引くため。D-73-03） --}}
        <div class="hud-board">
        {{-- アークリアクターから各パネルへの線（js/dashboard/connectors.js が描く。普段は薄く、マウスを乗せているパネルの線は明るくして電気を流す） --}}
        <svg class="hud-connectors" aria-hidden="true"></svg>
        {{-- アークリアクターから、AI の役のパネルへの線（js/dashboard/crew.js が描く。動いている役の線は明るくする。connectors.js は最初の svg に描くため、後ろに置く） --}}
        <svg class="hud-connectors hud-crew-connectors" aria-hidden="true"></svg>

        {{-- 詳細のパネルと、もとのパネルとをつなぐ線（js/dashboard/details.js が描く。D-208-05） --}}
        <svg class="hud-connectors hud-detail-connectors" aria-hidden="true"></svg>

        {{-- ワイドモニターの幅でだけ出す詳細のパネル（盤の外の左右の余白に置く。出す幅と位置は css/components/dashboard-wide.css。D-208-01）
             左：カテゴリ別（記事ステータスの詳しい版）・検索での結果（SEOスコアの詳しい版）、右：流入元と人気の記事（アクセス解析の詳しい版）・収益の推移（収益サマリーの詳しい版） --}}
        <aside class="hud-wide-side hud-wide-left">
            @include('themes.ironman.components.dashboard.category-panel', ['categories' => $overview['categories'] ?? null, 'linksPanel' => $panels['links']])
            @include('themes.ironman.components.dashboard.search-panel', ['search' => $overview['search'] ?? null])
        </aside>
        <aside class="hud-wide-side hud-wide-right">
            @include('themes.ironman.components.dashboard.access-detail-panel', ['detail' => $overview['access_detail'] ?? null, 'state' => $overview['access']['state'] ?? 'none'])
            @include('themes.ironman.components.dashboard.revenue-detail-panel', ['detail' => $overview['revenue_detail'] ?? null, 'state' => $overview['revenue']['state'] ?? 'none'])
        </aside>

        {{-- アークリアクター・左右の列のパネル・AI の稼働状況・定期実行（並べる位置は css/components/dashboard-panels.css。D-206-01） --}}
        <div class="hud-core">
            <div class="hud-panels hud-panels-left">
                @include('themes.ironman.components.dashboard.articles-panel', ['articles' => $overview['articles'] ?? null, 'linksPanel' => $panels['links'], 'brokenLinks' => (int) $brokenLinks])
                @include('themes.ironman.components.dashboard.seo-panel', ['seo' => $overview['seo'] ?? null, 'gaugeSize' => 180])
                @include('themes.ironman.components.status-panel', ['panel' => $panels['affiliate']])
            </div>

            <div class="hud-reactor">
                @include('themes.ironman.components.reactor', ['reactorState' => $systemState, 'reactorBusy' => $systemBusy, 'reactorStatusUrl' => route('api.reactor.status')])
            </div>

            <div class="hud-panels hud-panels-right">
                @include('themes.ironman.components.dashboard.access-panel', ['access' => $overview['access'] ?? null])
                @include('themes.ironman.components.dashboard.revenue-panel', ['revenue' => $overview['revenue'] ?? null])
                @include('themes.ironman.components.status-panel', ['panel' => $panels['credit']])
                @include('themes.ironman.components.dashboard.database-panel', ['database' => $overview['database'] ?? null])
            </div>

            {{-- AI の稼働状況（D-164-03。見出しの帯は出さない） --}}
            @include('themes.ironman.components.ai-crew', ['aiCrew' => $aiCrew, 'withBar' => false])

            {{-- 定期実行（以前の「同期」「定期実行」「WordPress」のパネルをまとめたもの） --}}
            <div class="hud-schedule-slot">
                @include('themes.ironman.components.dashboard.schedule-panel', ['panels' => $panels, 'schedule' => $schedule, 'sync' => $syncStatus['state'] ?? 'idle'])
            </div>
        </div>

        {{-- 種類ごとの入口のパネルは、ヘッダーのメニューバーに移した（D-167-01） --}}
        </div>


        <script src="{{ app(\App\Services\ThemeService::class)->assetUrl('js/dashboard/connectors.js') }}" defer></script>
        <script src="{{ app(\App\Services\ThemeService::class)->assetUrl('js/dashboard/crew.js') }}" defer></script>
        <script src="{{ app(\App\Services\ThemeService::class)->assetUrl('js/dashboard/details.js') }}" defer></script>
        <script src="{{ app(\App\Services\ThemeService::class)->assetUrl('js/dashboard/schedule.js') }}" defer></script>

        {{-- 未確認のお知らせのポップアップ（D-74） --}}
        @include('notices.popup')
        {{-- パネルの枠を流れる電気は、全画面共通の js/script.js（startPanelFlow） --}}

    @endif

@endsection
