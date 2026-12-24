{{--
    検索での結果のパネル（ironman のトップページ。ワイドモニターの幅でだけ出す。D-208-02）
    SEOスコアの詳しい版。SEOスコアの4つの項目は「やったこと」の点数なので、その結果として Google の検索での2つを円グラフ（partials/score-gauge。
    SEOスコアと同じ部品・動き）で並べる。下に内訳。判定は2つのうち悪い方（区切りは DashboardDetailService の INDEX_GRADES・TOP10_GRADES）
    ・インデックス率：公開中の記事のうち、Google の登録の確認（URL 検査）で「登録済み」の割合（確認した記事のうち）。下に登録済み・未登録の数
    ・1ページ目の割合：Search Console の28日で検索に出た公開中の記事のうち、平均掲載順位が10位以内の割合。下に平均順位・クリック率
    受け取る値：$search（DashboardDetailService::search。ブログを選んでいなければ null）
--}}
@php
    $state = $search['state'] ?? 'none';
    $grades = fn (array $limits) => [[$limits[0], 'good', '良好'], [$limits[1], 'mid', '改善が必要'], [-INF, 'bad', '不良']];
@endphp
<section class="hud-panel hud-detail-panel hud-search-panel" data-state="{{ $state }}" data-detail-of="seo">
    @include('themes.ironman.components.dashboard.panel-head', ['code' => 'SEO DETAIL', 'label' => '検索での結果', 'state' => $state])
    @if ($search === null)
        <p class="hud-panel-value">ブログ未選択</p>
    @else
        <div class="hud-detail-gauges">
            <div class="hud-detail-gauge" title="公開中の記事のうち、Google の登録の確認（URL 検査）で「登録済み」の割合（確認した記事のうち）">
                @include('partials.score-gauge', ['score' => $search['index']['rate'], 'decimals' => 0, 'size' => 150, 'unit' => 'percent', 'english' => 'INDEX', 'grades' => $grades(\App\Services\Dashboard\DashboardDetailService::INDEX_GRADES)])
                <div class="hud-detail-caption">
                    <b>インデックス率</b>
                    <ul class="hud-detail-facts">
                        <li><span>登録済み</span><b>{{ number_format($search['index']['indexed']) }}件</b></li>
                        <li><span>未登録</span><b>{{ number_format($search['index']['inspected'] - $search['index']['indexed']) }}件</b></li>
                    </ul>
                </div>
            </div>
            <div class="hud-detail-gauge" title="Search Console の28日で検索に出た公開中の記事のうち、平均掲載順位が10位以内の割合">
                @include('partials.score-gauge', ['score' => $search['top']['rate'], 'decimals' => 0, 'size' => 150, 'unit' => 'percent', 'english' => 'TOP 10', 'grades' => $grades(\App\Services\Dashboard\DashboardDetailService::TOP10_GRADES)])
                <div class="hud-detail-caption">
                    <b>1ページ目の割合</b>
                    <ul class="hud-detail-facts">
                        <li><span>平均順位</span><b>{{ $search['top']['position'] === null ? '-' : $search['top']['position'] . '位' }}</b></li>
                        <li><span>クリック率</span><b>{{ $search['top']['ctr'] === null ? '-' : $search['top']['ctr'] . '%' }}</b></li>
                    </ul>
                </div>
            </div>
        </div>
        <footer class="hud-panel-foot">
            <a href="{{ route('google.index-status') }}">インデックスの状況</a>
            <a href="{{ route('analytics.performance') }}">記事の実績</a>
        </footer>
    @endif
</section>
