{{--
    表示項目の設定をする一覧の、表の下の行（D-153-06。docs/BLOGOS_UI.md 3-9）。
    左に「全 ○件 を表示」（ページが複数なら「全 ○件 中 a〜b件 を表示」。「件」は数字より少し小さく。D-217-04）、同じ行の右端にページ送り。
    ページ送りは、ページが1つ（0件を含む）でも「« 前へ 1 次へ »」で出す（前へ・次へは押せない形。D-166-01）。
    partials/list/list-panel から $paginator->links('partials.list.pager') で出す（ページが1つでも出す）。
--}}
<nav class="list-pager" role="navigation" aria-label="ページ送り">
    @if ($paginator->hasPages())
        <p>全 {{ number_format($paginator->total()) }}<span class="num-unit">件</span> 中 {{ number_format($paginator->firstItem()) }}〜{{ number_format($paginator->lastItem()) }}<span class="num-unit">件</span> を表示</p>
    @else
        <p>全 {{ number_format($paginator->total()) }}<span class="num-unit">件</span> を表示</p>
    @endif
    <p class="list-pages">
        @if ($paginator->onFirstPage())
            <span>« 前へ</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev">« 前へ</a>
        @endif
        @foreach ($elements as $element)
            @if (is_string($element))
                <span>{{ $element }}</span>
            @endif
            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <strong aria-current="page">{{ $page }}</strong>
                    @else
                        <a href="{{ $url }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next">次へ »</a>
        @else
            <span>次へ »</span>
        @endif
    </p>
</nav>
