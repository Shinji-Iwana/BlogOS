{{--
    収益サマリーのパネル（ironman のトップページ。D-206-01）
    AdSense の最後の日の月の、月初からの収益（「合計」は金額の左。D-213-02）と、先月の同じ日までとの増減（増えたら青・減ったら赤。D-213-02）。下に、サービスごとの行（左にサービスのアイコン。images/revenue）。
    今は AdSense だけ実際の値で、A8.net・Amazon アソシエイト・もしもアフィリエイトは、つなぐ仕組みがまだないため「未連携」（薄く出す）。
    判定：先月の同じ日までより 20% 以上減ったら CAUTION（比べる値がなければ STANDBY。DashboardOverviewService）
    受け取る値：$revenue（DashboardOverviewService::revenue。ブログを選んでいなければ null）
--}}
@php
    $theme = app(\App\Services\ThemeService::class);
    $state = $revenue['state'] ?? 'none';
    $change = $revenue['change'] ?? null;
    $rows = [
        ['adsense', 'Google AdSense', $revenue !== null && $revenue['month'] !== null ? '¥' . number_format($revenue['adsense']) : '-', $change === null ? '' : ($change >= 0 ? '+' : '') . $change . '%', false, $change !== null && $change < 0],
        ['a8', 'A8.net', '未連携', '', true, false],
        ['amazon', 'Amazon アソシエイト', '未連携', '', true, false],
        ['moshimo', 'もしもアフィリエイト', '未連携', '', true, false],
    ];
@endphp
<section class="hud-panel hud-status-panel hud-revenue-panel" data-state="{{ $state }}">
    @include('themes.ironman.components.dashboard.panel-head', ['code' => 'REVENUE', 'label' => '収益サマリー' . ($revenue['month'] ?? null ? '（' . $revenue['month']->format('n') . '月）' : ''), 'state' => $state])
    @if ($revenue === null)
        <p class="hud-panel-value">ブログ未選択</p>
    @else
        <div class="hud-hero">
            <span class="hud-hero-unit">合計</span>
            <span class="hud-hero-value">¥{{ number_format($revenue['adsense']) }}</span>
            @if ($change !== null)
                <span class="hud-hero-change {{ $change >= 0 ? 'is-up' : 'is-down' }}">{{ $change >= 0 ? '▲ +' : '▼ ' }}{{ $change }}%<small>先月の同じ日まで比</small></span>
            @endif
        </div>
        <ul class="hud-rows hud-revenue-rows">
            @foreach ($rows as [$icon, $label, $value, $delta, $dummy, $down])
                <li @class(['is-dummy' => $dummy])>
                    <img class="hud-row-mark" src="{{ $theme->assetUrl("images/revenue/{$icon}.svg") }}" alt="" width="18" height="18">
                    <span class="hud-row-name">{{ $label }}</span>
                    <span class="hud-row-num">{{ $value }}</span>
                    <span @class(['hud-row-delta', 'is-down' => $down])>{{ $delta }}</span>
                </li>
            @endforeach
        </ul>
        <footer class="hud-panel-foot">
            <a href="{{ route('analytics.adsense') }}">AdSense</a>
        </footer>
    @endif
</section>
