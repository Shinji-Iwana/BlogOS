{{--
    アクセス解析のパネル（ironman のトップページ。D-206-01）
    GA4 の最後の日までの30日の PV の合計と、その前の30日との増減・ユーザーの数・1日の平均と、日ごとの PV の棒グラフ
    （棒は、アークリアクターの外を回る電子の輪のような濃い青のグラデーション。棒にマウスを乗せると、その日の PV）。
    判定：前の30日より 20% 以上減ったら CAUTION（比べる値がなければ STANDBY。DashboardOverviewService）
    受け取る値：$access（DashboardOverviewService::access。ブログを選んでいなければ null）
--}}
@php
    $state = $access['state'] ?? 'none';
    $chart = null;
    if ($access !== null && $access['days'] !== []) {
        // 棒グラフ（幅 300・高さ 96 の中に、30日分。縦の目盛りは 0・半分・上の端）
        $width = 300;
        $height = 96;
        $max = max(10, max($access['days']));
        $step = $max > 200 ? 100 : ($max > 100 ? 50 : 20);
        $top = (int) (ceil($max / $step) * $step);
        $barWidth = $width / count($access['days']);
        $bars = [];
        foreach (array_values($access['days']) as $i => $views) {
            $barHeight = max(round($views / $top * $height, 1), 0.8);
            $bars[] = ['x' => 24 + $i * $barWidth + 1.6, 'y' => 6 + $height - $barHeight, 'w' => $barWidth - 3.2, 'h' => $barHeight, 'date' => \Carbon\Carbon::parse(array_keys($access['days'])[$i]), 'views' => $views];
        }
        $ticks = array_map(fn ($t) => ['y' => 6 + $height - $t / $top * $height, 'label' => number_format($t)], [0, $top / 2, $top]);
        $labels = array_map(fn ($k) => ['x' => 24 + $k * $barWidth + $barWidth / 2, 'label' => \App\Support\DisplayTime::monthDay($access['from']->copy()->addDays($k))], [0, 7, 14, 21, count($access['days']) - 1]);
        $chart = compact('width', 'height', 'bars', 'ticks', 'labels');
    }
@endphp
<section class="hud-panel hud-status-panel hud-access-panel" data-state="{{ $state }}">
    @include('themes.ironman.components.dashboard.panel-head', ['code' => 'ACCESS', 'label' => 'アクセス解析（直近30日）', 'state' => $state])
    @if ($access === null)
        <p class="hud-panel-value">ブログ未選択</p>
    @elseif ($chart === null)
        <p class="hud-panel-value">データなし</p>
        <p class="hud-panel-line">Google アナリティクスのデータを取得すると出ます</p>
    @else
        <div class="hud-hero">
            <span class="hud-hero-value">{{ number_format($access['pv']) }}</span>
            <span class="hud-hero-unit hud-hero-unit-value">PV</span>
            @if ($access['change'] !== null)
                <span class="hud-hero-change {{ $access['change'] >= 0 ? 'is-up' : 'is-down' }}">{{ $access['change'] >= 0 ? '▲ +' : '▼ ' }}{{ $access['change'] }}%<small>前の30日比</small></span>
            @endif
        </div>
        {{-- iPad の横向きの幅では、途中で折り返さないよう「ユーザー ○人」と「1日平均 ○ PV（期間）」の2行にする（「 / 」は出さない。D-222-03） --}}
        <p class="hud-hero-sub"><span class="hud-hero-sub-part">ユーザー {{ number_format($access['users']) }}人</span><span class="hud-hero-sub-sep"> / </span><span class="hud-hero-sub-part">1日平均 {{ number_format($access['pv'] / count($access['days'])) }} PV（{{ \App\Support\DisplayTime::monthDay($access['from']) }}〜{{ \App\Support\DisplayTime::monthDay($access['to']) }}）</span></p>
        <svg class="hud-access-chart" viewBox="0 0 330 {{ $chart['height'] + 26 }}" role="img" aria-label="日ごとの PV">
            <defs>
                <linearGradient id="hud-access-bar" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="#8fe9ff"/><stop offset="0.18" stop-color="#2fb8ff"/><stop offset="0.55" stop-color="#0b62d6"/><stop offset="1" stop-color="#05205e"/>
                </linearGradient>
                <linearGradient id="hud-access-floor" x1="0" y1="0" x2="1" y2="0">
                    <stop offset="0" stop-color="#66d9ff" stop-opacity="0"/><stop offset="0.5" stop-color="#66d9ff" stop-opacity="0.9"/><stop offset="1" stop-color="#66d9ff" stop-opacity="0"/>
                </linearGradient>
            </defs>
            <g class="hud-access-axis">
                @foreach ($chart['ticks'] as $tick)
                    <line x1="24" x2="{{ 24 + $chart['width'] }}" y1="{{ round($tick['y'], 1) }}" y2="{{ round($tick['y'], 1) }}"/>
                    <text x="20" y="{{ round($tick['y'] + 3, 1) }}">{{ $tick['label'] }}</text>
                @endforeach
            </g>
            <g class="hud-access-bars">
                @foreach ($chart['bars'] as $bar)
                    <g>
                        <title>{{ \App\Support\DisplayTime::monthDay($bar['date']) }}：{{ number_format($bar['views']) }} PV</title>
                        <rect class="hud-access-bar" x="{{ round($bar['x'], 1) }}" y="{{ round($bar['y'], 1) }}" width="{{ round($bar['w'], 1) }}" height="{{ round($bar['h'], 1) }}"/>
                        <rect class="hud-access-cap" x="{{ round($bar['x'], 1) }}" y="{{ round($bar['y'], 1) }}" width="{{ round($bar['w'], 1) }}" height="1.4"/>
                    </g>
                @endforeach
            </g>
            <rect class="hud-access-floor" x="24" y="{{ 6 + $chart['height'] }}" width="{{ $chart['width'] }}" height="1.2"/>
            <g class="hud-access-axis-x">
                @foreach ($chart['labels'] as $label)
                    <text x="{{ round($label['x'], 1) }}" y="{{ $chart['height'] + 20 }}">{{ $label['label'] }}</text>
                @endforeach
            </g>
        </svg>
        <footer class="hud-panel-foot">
            <a href="{{ route('analytics.index') }}">分析</a>
        </footer>
    @endif
</section>
