{{--
    カテゴリ別のパネルの1行の5つの数（components/dashboard/category-panel。D-208-01）。0 は「–」で薄く、内部リンク切れは状態の色
    受け取る値：$counts（published・drafts・future・rewrite・broken の数）
--}}
@foreach (\App\Services\Dashboard\DashboardDetailService::ARTICLE_KEYS as $key)
    <span class="hud-cat-num{{ $counts[$key] === 0 ? ' is-zero' : '' }}{{ $key === 'broken' && $counts[$key] > 0 ? ' is-broken' : '' }}">{{ $counts[$key] === 0 ? '–' : number_format($counts[$key]) }}</span>
@endforeach
