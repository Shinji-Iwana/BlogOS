{{--
    PageSpeed Insights情報（メニューの「情報 → PageSpeed Insights情報」。D-78）

    選択中のブログの、PageSpeed Insights の測定の結果のまとめ。端末（携帯・デスクトップ）を切り替える（初めは携帯。Google は携帯の表示で評価するため）。
    ・サイト全体：トップページの最新の結果（今すぐ測定できる）
    ・記事のまとめ：記事ごとの最新の結果の、区分ごとの平均と判定の分布・実際の利用者の判定の分布
    ・多い問題：多くの記事で合格しなかった項目（テーマ・プラグインで直す問題の目安）
    ・記事ごとの最新の結果：点数の低い順（並びの区分を選べる）
--}}

@extends('layouts.app')

@section('content')

    @php
        $report = \App\Services\PageSpeed\PageSpeedReportService::class;
        $strategyLabel = \App\Models\PageSpeedRun::STRATEGIES[$strategy];
    @endphp

    <h1>PageSpeed Insights情報 @include('partials.tip', ['tip' => "選択中のブログの記事とトップページを、PageSpeed Insights で測った結果のまとめです（定期実行で毎週。記事ごとの記録は「履歴 → PageSpeed Insightsとの同期履歴」）。\n点数（0〜100）は、90以上が良好・50以上が改善が必要・50未満が不良です。\nGoogle は携帯の表示で評価するため、携帯の結果を主に見てください。"])</h1>

    <p><a href="{{ route('pagespeed.runs.index') }}">PageSpeed Insightsとの同期履歴</a></p>

    @unless ($configured)
        <p class="text-error">PageSpeed Insights の APIキーが設定されていません（.env の GOOGLE_PAGESPEED_API_KEY）。設定するまで測りません。</p>
    @endunless

    @include('partials.history-last', ['label' => '最後の測定', 'at' => $latest?->started_at, 'result' => $latest ? $latest->strategyLabel() . ' / ' . $latest->statusLabel() : null])

    @include('partials.flash')

    @if (! $blog)
        <p>ブログが選択されていません。</p>
    @else

        {{-- 表示条件：端末 --}}
        <section class="panel">
        <h2>表示条件</h2>
        <form method="GET" action="{{ route('pagespeed.index') }}">
            <table class="form-grid">
                <tbody>
                    <tr>
                        <th><label for="pagespeed-strategy">端末</label></th>
                        <td>
                            <select name="strategy" id="pagespeed-strategy">
                                @foreach (\App\Models\PageSpeedRun::STRATEGIES as $value => $label)
                                    <option value="{{ $value }}" @selected($strategy === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p class="filter-actions"><button class="btn-secondary" type="submit">切り替える</button></p>
        </form>
        </section>

        {{-- サイト全体：トップページ --}}
        <section class="panel">
        <h2>トップページ（{{ $strategyLabel }}）</h2>
        @if ($home)
            {{-- 表の上に、4つの区分の点数の円グラフ（記事の画面と同じ。D-78-11）。合格しなかった項目は、下のパネル（D-196-01） --}}
            @include('pagespeed.gauges', ['runs' => [$strategyLabel => $home]])
            @include('pagespeed.scores', ['runs' => [$strategyLabel => $home]])
        @else
            <p>まだ測っていません。</p>
        @endif
        <form method="POST" action="{{ route('pagespeed.measure') }}" class="filter-actions">
            @csrf
            @include('partials.selected-blog-field')
            <button type="submit" class="btn-secondary">@include('partials.button-icon', ['to' => 'blogos'])トップページを今すぐ測定</button>
        </form>
        </section>

        {{-- トップページの合格しなかった項目：最新の結果の共通の表（PageSpeed Insights詳細と同じパネル。D-196-01。以前は「トップページ」パネルの中のたたんだ列挙） --}}
        @include('pagespeed.audit-panel', ['title' => "トップページ（{$strategyLabel}）：合格しなかった項目", 'run' => $home, 'list' => $homeAudits])

        {{-- 記事のまとめ --}}
        <section class="panel">
        <h2>記事のまとめ（{{ $strategyLabel }}）</h2>
        <p>測った記事：{{ number_format($summary['measured']) }}件（公開中の記事 {{ number_format($summary['published']) }}件。記事ごとの最新の結果から）</p>
        @if ($summary['measured'] > 0)
            {{-- 表の上に、区分ごとの平均の円グラフ（小数第1位まで。D-78-11） --}}
            @include('pagespeed.gauges', ['decimals' => 1, 'rows' => ['記事の平均' => [
                'sub'    => number_format($summary['measured']) . '件の平均',
                'scores' => collect($summary['categories'])->map(fn ($category) => $category['average'])->all(),
                'none'   => 'データなし',
            ]]])
            <div style="overflow-x:auto;">
                <table class="data">
                    <thead><tr><th>区分</th><th>平均</th><th>良好（90以上）</th><th>改善が必要（50〜89）</th><th>不良（50未満）</th></tr></thead>
                    <tbody>
                        @foreach ($summary['categories'] as $category)
                            <tr>
                                <td style="white-space:nowrap;">{{ $category['label'] }}</td>
                                <td class="cell-num">{{ $category['average'] ?? '-' }}</td>
                                @foreach ($category['grades'] as $count)
                                    <td class="cell-num">{{ number_format($count) }}件</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p>
                実際の利用者の判定（記事） @include('partials.tip', ['tip' => 'Chrome の利用者の記録（直近28日）がある記事だけです。アクセスが少ない記事にはありません。'])：
                @forelse ($summary['field'] as $category => $count)
                    {{ \App\Models\PageSpeedRun::FIELD_CATEGORIES[$category] ?? $category }} {{ $count }}件@if (! $loop->last) / @endif
                @empty
                    データのある記事はありません。
                @endforelse
            </p>
        @endif
        </section>

        {{-- 多い問題 --}}
        <section class="panel">
        <h2>多い問題（{{ $strategyLabel }}）@include('partials.tip', ['tip' => "記事ごとの最新の結果で、合格しなかった記事の数の多い問題の上位20件です（最初は、記事の数の多い順。見出しを押すと並べ替えます）。\n多くの記事に出る問題は、記事ごとではなく、テーマ・プラグイン・サーバーの設定で直せることが多いです。"])</h2>
        {{-- 表は、共通の一覧パネルと同じ見た目。見出しで並べ替え、最初は記事の数の多い順（D-177-01） --}}
        @include('partials.list.sortable-table', [
            'list'    => $failures,
            'columns' => [['heading' => '項目', 'key' => 'title'], ['heading' => '区分', 'key' => 'categories'], ['heading' => '記事の数', 'key' => 'count']],
            'row'     => 'pagespeed.partials.failure-row',
        ])
        </section>

        {{-- 記事ごとの最新の結果。表は、共通の一覧パネルと同じ見た目。見出しで並べ替え、最初はパフォーマンスの低い順（D-177-01。以前の「並び：」のリンクはなくした） --}}
        <section class="panel">
        <h2>記事ごとの最新の結果（{{ $strategyLabel }}）</h2>
        @include('partials.list.sortable-table', [
            'list'    => $articles,
            'columns' => [['heading' => '記事', 'key' => 'target'], ['heading' => 'パフォーマンス', 'key' => 'performance'], ['heading' => 'ユーザー補助', 'key' => 'accessibility'], ['heading' => 'おすすめの方法', 'key' => 'best'], ['heading' => 'SEO', 'key' => 'seo'],
                ['heading' => 'LCP', 'key' => 'lcp'], ['heading' => 'CLS', 'key' => 'cls'], ['heading' => 'TBT', 'key' => 'tbt'], ['heading' => '実際の利用者', 'key' => 'field'], ['heading' => '測定日時', 'key' => 'at']],
            'row'     => 'pagespeed.partials.article-row',
            'empty'   => 'まだ測っていません。',
        ])
        </section>

    @endif

@endsection
