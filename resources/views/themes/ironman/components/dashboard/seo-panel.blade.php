{{--
    SEOスコアのパネル（ironman のトップページ。D-206-01）
    上に SEOスコア（4つの項目の平均）の円グラフ（partials/score-gauge。動きは画面「アニメーション」の「スコアの円グラフ」で選んだ種類）、
    下に4つの項目（内部リンク・コンテンツ品質・検索エンジン向け・ページの速さ）の横棒と点数。
    横棒の色と、パネルの判定は、円グラフの区切りと同じ（90 以上 青・50 以上 黄・それ未満 赤）
    受け取る値：$seo（DashboardOverviewService::seo。ブログを選んでいなければ null）、$gaugeSize（円グラフの大きさ。px）
--}}
@php
    $state = $seo['state'] ?? 'none';
@endphp
<section class="hud-panel hud-status-panel hud-seo-panel" data-state="{{ $state }}">
    @include('themes.ironman.components.dashboard.panel-head', ['code' => 'SEO', 'label' => 'SEOスコア', 'state' => $state])
    @if ($seo === null)
        <p class="hud-panel-value">ブログ未選択</p>
    @else
        <div class="hud-seo-body">
            <div class="hud-seo-gauge">
                @include('partials.score-gauge', ['score' => $seo['score'], 'decimals' => 0, 'size' => $gaugeSize, 'english' => 'SEO SCORE', 'grades' => [[90.0, 'good', '良好'], [50.0, 'mid', '改善が必要'], [-INF, 'bad', '不良']]])
            </div>
            <ul class="hud-meters">
                @foreach ($seo['parts'] as $part)
                    <li title="{{ $part['tip'] }}" data-state="{{ $part['state'] }}">
                        <span class="hud-row-name">{{ $part['label'] }}</span>
                        <span class="hud-meter"><span style="width: {{ (int) round($part['value'] ?? 0) }}%"></span></span>
                        <span class="hud-row-num">{{ $part['value'] === null ? '-' : number_format($part['value']) }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
        <footer class="hud-panel-foot">
            <a href="{{ route('pagespeed.index') }}">PageSpeed Insights情報</a>
        </footer>
    @endif
</section>
