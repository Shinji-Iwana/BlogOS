{{--
    DB の使用率のパネル（ironman のトップページ。D-206-01）
    BlogOS の DB と、ブログの WordPress の DB の使用率を、SEOスコアと同じ円グラフ（partials/score-gauge。単位は %）で横に2つ並べ、右に名前と容量。
    円グラフは小さいため、中は数字と % と状態（余裕・注意・逼迫）だけにする（ほかの文字は CSS で出さない）。
    使用率は、XServer情報と同じ計算（データと索引の合計 ÷ 上限の設定 BLOGOS_DB_CAPACITY_MB）。
    判定：2つのうち高いほうで、50% 未満 NORMAL・80% 未満 CAUTION・それ以上 ALERT（DashboardOverviewService）。下のリンクはない
    受け取る値：$database（DashboardOverviewService::database。ブログを選んでいなければ null）
--}}
@php
    $state = $database['state'] ?? 'none';
    $grades = [[\App\Services\Dashboard\DashboardOverviewService::DB_ERROR_PERCENT, 'bad', '逼迫'], [\App\Services\Dashboard\DashboardOverviewService::DB_WARN_PERCENT, 'mid', '注意'], [-INF, 'good', '余裕']];
@endphp
<section class="hud-panel hud-status-panel hud-db-panel" data-state="{{ $state }}">
    @include('themes.ironman.components.dashboard.panel-head', ['code' => 'DATABASE', 'label' => 'DB の使用率', 'state' => $state])
    @if ($database === null)
        <p class="hud-panel-value">ブログ未選択</p>
    @else
        <div class="hud-db-body">
            @foreach ($database['items'] as $item)
                <figure class="hud-db-item" title="{{ $item['label'] }}{{ $item['sub'] !== '' ? '（' . $item['sub'] . '）' : '' }} の DB：{{ $item['bytes'] !== null ? number_format($item['bytes'] / 1048576, 1) . ' MB' : '見つからない' }}{{ $database['capacity_bytes'] ? ' ／ 上限 ' . number_format($database['capacity_bytes'] / 1048576) . ' MB' : '' }}">
                    @include('partials.score-gauge', ['score' => $item['percent'], 'decimals' => 1, 'size' => 75, 'unit' => 'percent', 'english' => strtoupper($item['key']) . ' DB', 'noneLabel' => '不明', 'grades' => $grades])
                    <figcaption>
                        {{ $item['label'] }}
                        @if ($item['sub'] !== '')
                            <small>{{ $item['sub'] }}</small>
                        @endif
                        <small>{{ $item['bytes'] !== null ? number_format($item['bytes'] / 1048576, 1) . ' MB' : '-' }}</small>
                    </figcaption>
                </figure>
            @endforeach
        </div>
    @endif
</section>
