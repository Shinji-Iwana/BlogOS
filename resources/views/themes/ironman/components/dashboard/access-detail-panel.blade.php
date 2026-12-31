{{--
    流入元と人気の記事のパネル（ironman のトップページ。ワイドモニターの幅でだけ出す。D-208-03）
    アクセス解析の詳しい版。アクセス解析と同じ30日の、流入元（GA4 のチャネル。上位3つとその他）の PV の割合の横棒と、よく読まれた記事 TOP5。
    判定はアクセス解析と同じ
    受け取る値：$detail（DashboardDetailService::access。ブログを選んでいなければ null）、$state（アクセス解析の判定）
--}}
<section class="hud-panel hud-detail-panel hud-access-detail-panel" data-state="{{ $state }}" data-detail-of="access">
    @include('themes.ironman.components.dashboard.panel-head', ['code' => 'ACCESS DETAIL', 'label' => '流入元と人気の記事', 'state' => $state])
    @if ($detail === null || $detail['to'] === null)
        <p class="hud-panel-value">{{ $detail === null ? 'ブログ未選択' : 'データなし' }}</p>
    @else
        <p class="hud-detail-sub">流入元（{{ \App\Support\DisplayTime::monthDay($detail['from']) }}〜{{ \App\Support\DisplayTime::monthDay($detail['to']) }}・PV の割合）</p>
        <ul class="hud-meters hud-detail-meters">
            @foreach ($detail['channels'] as $channel)
                <li title="{{ $channel['english'] }}">
                    <span class="hud-row-name">{{ $channel['name'] }}<small>{{ $channel['english'] }}</small></span>
                    <span class="hud-meter"><span style="width: {{ max(1, (int) round($channel['percent'])) }}%"></span></span>
                    <span class="hud-detail-num">{{ $channel['percent'] }}<small class="hud-detail-unit">%</small></span>
                </li>
            @endforeach
        </ul>
        <p class="hud-detail-sub">よく読まれた記事 TOP5</p>
        <ol class="hud-detail-ranking">
            @foreach ($detail['pages'] as $rank => $page)
                <li title="{{ $page['title'] }}">
                    <span class="hud-rank">{{ $rank + 1 }}</span>
                    <span class="hud-row-name">{{ $page['title'] }}</span>
                    <span class="hud-detail-num">{{ number_format($page['pv']) }}<small class="hud-detail-unit">PV</small></span>
                </li>
            @endforeach
        </ol>
        <footer class="hud-panel-foot">
            <a href="{{ route('analytics.performance') }}">記事の実績</a>
        </footer>
    @endif
</section>
