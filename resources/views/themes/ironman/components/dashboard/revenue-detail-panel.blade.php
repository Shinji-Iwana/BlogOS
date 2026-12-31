{{--
    収益の推移のパネル（ironman のトップページ。ワイドモニターの幅でだけ出す。D-208-04）
    収益サマリーの詳しい版。AdSense の月ごとの収益（6か月の棒。棒の色はアクセス解析の棒と同じ。今月は月末の見込みまでを点線の枠で）と、
    今月の指標（月末の見込み・ページ RPM・広告のクリック率・クリック単価）。ほかの ASP はまだつないでいないため AdSense だけ。判定は収益サマリーと同じ
    受け取る値：$detail（DashboardDetailService::revenue。ブログを選んでいなければ null）、$state（収益サマリーの判定）
--}}
@php
    // 棒グラフ（幅 300・高さ 84 の中に6か月。上に金額、下に月）
    $chart = null;
    if ($detail !== null && $detail['to'] !== null) {
        $width = 300;
        $height = 84;
        $slot = $width / count($detail['months']);
        $barWidth = 26;
        $max = max(1, $detail['forecast'] ?? 0, ...array_column($detail['months'], 'earnings'));
        $scale = fn (float $value) => $value / $max * ($height - 18);
        $chart = ['width' => $width, 'height' => $height, 'bars' => []];
        foreach ($detail['months'] as $i => $month) {
            $current = $i === count($detail['months']) - 1;
            $x = $i * $slot + ($slot - $barWidth) / 2;
            $barHeight = max(1, $scale($month['earnings']));
            $forecastHeight = $current ? $scale((float) $detail['forecast']) : 0;
            $chart['bars'][] = [
                'x' => round($x, 1), 'w' => $barWidth, 'y' => round($height - $barHeight, 1), 'h' => round($barHeight, 1),
                'fy' => round($height - $forecastHeight, 1), 'fh' => round($forecastHeight, 1), 'current' => $current,
                'label' => $month['month']->format('n月'), 'value' => '¥' . number_format($month['earnings']), 'amount' => number_format($month['earnings']),
                'ty' => round($height - max($barHeight, $forecastHeight) - 5, 1), 'cx' => round($x + $barWidth / 2, 1),
            ];
        }
    }
    $metrics = $chart === null ? [] : [
        ['月末の見込み', 'Forecast', '¥' . number_format($detail['forecast']), '今月の1日あたりの収益 × 今月の日数'],
        ['ページ RPM', 'Page RPM', $detail['rpm'] === null ? '-' : '¥' . number_format($detail['rpm'], 1), '1,000 PV あたりの収益（AdSense の数えたページビュー）'],
        ['広告のクリック率', 'CTR', $detail['ctr'] === null ? '-' : number_format($detail['ctr'], 2) . '%', '広告の表示回数のうち、クリックされた割合'],
        ['クリック単価', 'CPC', $detail['cpc'] === null ? '-' : '¥' . number_format($detail['cpc'], 1), '1クリックあたりの収益'],
    ];
@endphp
<section class="hud-panel hud-detail-panel hud-revenue-detail-panel" data-state="{{ $state }}" data-detail-of="revenue">
    @include('themes.ironman.components.dashboard.panel-head', ['code' => 'REVENUE DETAIL', 'label' => '収益の推移', 'state' => $state])
    @if ($chart === null)
        <p class="hud-panel-value">{{ $detail === null ? 'ブログ未選択' : 'データなし' }}</p>
    @else
        <p class="hud-detail-sub">月ごとの収益（AdSense・6か月）</p>
        <svg class="hud-rev-chart" viewBox="0 0 {{ $chart['width'] }} {{ $chart['height'] + 18 }}" role="img" aria-label="月ごとの収益">
            @foreach ($chart['bars'] as $bar)
                @if ($bar['current'])
                    <rect class="hud-rev-forecast" x="{{ $bar['x'] }}" y="{{ $bar['fy'] }}" width="{{ $bar['w'] }}" height="{{ $bar['fh'] }}" rx="3"><title>月末の見込み ¥{{ number_format($detail['forecast']) }}</title></rect>
                @endif
                <rect class="hud-rev-bar{{ $bar['current'] ? ' is-current' : '' }}" x="{{ $bar['x'] }}" y="{{ $bar['y'] }}" width="{{ $bar['w'] }}" height="{{ $bar['h'] }}" rx="3"><title>{{ $bar['label'] }} {{ $bar['value'] }}</title></rect>
                {{-- ¥ は数字より少し小さく（D-213-04。SVG の中は共通の処理（blogos.js）が変えないため、ここで tspan に入れる。D-222-02） --}}
                <text class="hud-rev-value" x="{{ $bar['cx'] }}" y="{{ $bar['ty'] }}"><tspan class="num-unit">¥</tspan>{{ $bar['amount'] }}</text>
                <text class="hud-rev-label" x="{{ $bar['cx'] }}" y="{{ $chart['height'] + 14 }}">{{ $bar['label'] }}</text>
            @endforeach
        </svg>
        <p class="hud-detail-sub">{{ $detail['to']->format('n月') }}の指標（{{ \App\Support\DisplayTime::monthDay($detail['to']) }}まで）</p>
        <ul class="hud-detail-metrics">
            @foreach ($metrics as [$label, $english, $value, $tip])
                <li title="{{ $tip }}">
                    <span class="hud-row-name">{{ $label }}<small>{{ $english }}</small></span>
                    <span class="hud-detail-num">{{ $value }}</span>
                </li>
            @endforeach
        </ul>
        <footer class="hud-panel-foot">
            <a href="{{ route('analytics.adsense') }}">AdSense</a>
        </footer>
    @endif
</section>
