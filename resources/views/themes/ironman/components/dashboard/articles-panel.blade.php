{{--
    記事ステータスのパネル（ironman のトップページ。D-206-01）
    公開済み（右に直近7日に公開した数）・下書き・予約投稿・リライト待ち（作業中の編集案）・内部リンク切れ（以前の「内部リンク」のパネルの値）を1行ずつ。
    内部リンク切れが1件以上あると、その行とパネルを内部リンクの状態の色にする。下のリンクは「投稿一覧」だけ
    受け取る値：$articles（DashboardOverviewService::articles。ブログを選んでいなければ null）、$linksPanel（状態のパネルの links）、$brokenLinks（内部リンク切れの数）
--}}
@php
    $icons = [
        'published' => '<path d="M4 12.5 9 17.5 20 6.5"/>',
        'drafts'    => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>',
        'future'    => '<rect x="3.5" y="5" width="17" height="15" rx="1.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/><path d="M12 13v3l2 1"/>',
        'rewrite'   => '<path d="M20 12a8 8 0 1 1-2.4-5.7"/><path d="M20 4v4.5h-4.5"/>',
        'broken'    => '<path d="M9.5 14.5 7.8 16.2a3.2 3.2 0 0 1-4.5-4.5L5 10"/><path d="m14.5 9.5 1.7-1.7a3.2 3.2 0 0 1 4.5 4.5L19 14"/><path d="M8 3.5 9 6M3.5 8 6 9M16 20.5 15 18M20.5 16 18 15"/>',
    ];
    $rows = $articles === null ? [] : [
        ['published', '公開済み', $articles['published'], $articles['published_week'] > 0 ? '+' . $articles['published_week'] : null, '記事の数（WordPress で公開中）。右は直近7日に公開した数'],
        ['drafts', '下書き', $articles['drafts'], null, 'WordPress の下書き'],
        ['future', '予約投稿', $articles['future'], null, 'WordPress で日時を決めて公開を待っているもの'],
        ['rewrite', 'リライト待ち', $articles['rewrite'], null, 'BlogOS の編集案のうち、まだ WordPress に反映していないもの（作業中）'],
        ['broken', '内部リンク切れ', $brokenLinks, null, '記事の中の内部リンクのうち、リンク先がないもの'],
    ];
    $state = $articles === null ? 'none' : ($brokenLinks > 0 ? $linksPanel['state'] : 'ok');
@endphp
<section class="hud-panel hud-status-panel hud-articles-panel" data-state="{{ $state }}">
    @include('themes.ironman.components.dashboard.panel-head', ['code' => 'ARTICLES', 'label' => '記事ステータス', 'state' => $state])
    @if ($articles === null)
        <p class="hud-panel-value">ブログ未選択</p>
    @else
        <ul class="hud-rows">
            @foreach ($rows as [$key, $label, $count, $delta, $tip])
                <li title="{{ $tip }}" @if ($key === 'broken' && $count > 0) data-state="{{ $linksPanel['state'] }}" @endif>
                    <svg class="hud-row-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons[$key] !!}</svg>
                    <span class="hud-row-name">{{ $label }}</span>
                    <span class="hud-row-num">{{ number_format($count) }}</span>
                    <span class="hud-row-delta">{{ $delta }}</span>
                </li>
            @endforeach
        </ul>
        <footer class="hud-panel-foot">
            <a href="{{ route('articles.index', ['type' => 'posts']) }}">投稿一覧</a>
        </footer>
    @endif
</section>
