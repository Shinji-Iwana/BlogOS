{{--
    カテゴリ別のパネル（ironman のトップページ。ワイドモニターの幅でだけ出す。D-208-01）
    記事ステータスの詳しい版。一番上のカテゴリごとに、記事ステータスと同じ5つ（公開済み・下書き・予約投稿・リライト待ち・内部リンク切れ）の数を1行ずつ。
    行を押すと下のカテゴリを開く。パネルの高さは決めておき、入りきらない分は表の部分をスクロールする（列の見出しは上に残す）。
    0 は「–」で薄く、内部リンク切れは状態の色。判定は記事ステータスと同じ（内部リンク切れがあれば、内部リンクの状態の色）
    受け取る値：$categories（DashboardDetailService::categories。ブログを選んでいなければ null）、$linksPanel（状態のパネルの links）
--}}
@php
    $icons = [
        'published' => ['公開済み', '<path d="M4 12.5 9 17.5 20 6.5"/>'],
        'drafts'    => ['下書き', '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>'],
        'future'    => ['予約投稿', '<rect x="3.5" y="5" width="17" height="15" rx="1.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/><path d="M12 13v3l2 1"/>'],
        'rewrite'   => ['リライト待ち', '<path d="M20 12a8 8 0 1 1-2.4-5.7"/><path d="M20 4v4.5h-4.5"/>'],
        'broken'    => ['内部リンク切れ', '<path d="M9.5 14.5 7.8 16.2a3.2 3.2 0 0 1-4.5-4.5L5 10"/><path d="m14.5 9.5 1.7-1.7a3.2 3.2 0 0 1 4.5 4.5L19 14"/><path d="M8 3.5 9 6M3.5 8 6 9M16 20.5 15 18M20.5 16 18 15"/>'],
    ];
    $state = $categories === null ? 'none' : ($categories['broken'] > 0 ? $linksPanel['state'] : 'ok');
@endphp
<section class="hud-panel hud-detail-panel hud-category-panel" data-state="{{ $state }}" data-detail-of="articles">
    @include('themes.ironman.components.dashboard.panel-head', ['code' => 'CATEGORY', 'label' => 'カテゴリ別', 'state' => $state])
    @if ($categories === null)
        <p class="hud-panel-value">ブログ未選択</p>
    @else
        <div class="hud-cat-table">
            <div class="hud-cat-row hud-cat-head">
                <span class="hud-cat-name">カテゴリ</span>
                @foreach ($icons as [$label, $path])
                    <span class="hud-cat-icon" title="{{ $label }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-label="{{ $label }}">{!! $path !!}</svg></span>
                @endforeach
            </div>
            @foreach ($categories['rows'] as $row)
                @if ($row['children'] === [])
                    <div class="hud-cat-row">
                        <span class="hud-cat-name">{{ $row['name'] }}</span>
                        @include('themes.ironman.components.dashboard.category-counts', ['counts' => $row['counts']])
                    </div>
                @else
                    <details class="hud-cat-group">
                        <summary class="hud-cat-row">
                            <span class="hud-cat-name">{{ $row['name'] }} <small>{{ count($row['children']) }}</small></span>
                            @include('themes.ironman.components.dashboard.category-counts', ['counts' => $row['counts']])
                        </summary>
                        @foreach ($row['children'] as $child)
                            <div class="hud-cat-row is-child" style="--depth: {{ $child['depth'] }}">
                                <span class="hud-cat-name">{{ $child['name'] }}</span>
                                @include('themes.ironman.components.dashboard.category-counts', ['counts' => $child['counts']])
                            </div>
                        @endforeach
                    </details>
                @endif
            @endforeach
        </div>
        <footer class="hud-panel-foot">
            <a href="{{ route('categories.index') }}">カテゴリ一覧</a>
        </footer>
    @endif
</section>
