{{--
    分析（選択中のブログのGoogleの指標）。保存済みのデータから表示する

    CTR・掲載順位は表示回数で重み付けして集計する。ユーザー数は日をまたいで足し合わせられないため表示しない（DATABASE 12-2）。
--}}

@extends('layouts.app')

@section('content')

    <h1>分析</h1>


    <p>
        期間：
        @foreach (\App\Http\Controllers\Analytics\AnalyticsController::PERIODS as $period)
            @if ($period === $days)
                <strong>{{ $period }}日</strong>
            @else
                {{-- 表の並べ替えはそのままにし、ページは1ページ目に戻す --}}
                <a href="{{ request()->fullUrlWithQuery(['days' => $period, 'articles_page' => null, 'unresolved_page' => null]) }}">{{ $period }}日</a>
            @endif
        @endforeach
        （{{ $from->toDateString() }}〜{{ $to->toDateString() }}）
    </p>

    <section class="panel">
    <h2>ブログ全体</h2>
    <table class="data">
        <tr>
            <th>GA4</th>
            <td>
                @if ($site['ga4'])
                    表示回数 {{ number_format($site['ga4']->views) }} / セッション {{ number_format($site['ga4']->sessions) }}
                    / エンゲージメントのあったセッション {{ number_format($site['ga4']->engaged_sessions) }}
                    / 平均エンゲージメント時間 {{ $site['ga4']->sessions > 0 ? round($site['ga4']->engagement_duration / $site['ga4']->sessions) : 0 }}秒/セッション
                @else
                    データなし
                @endif
            </td>
        </tr>
        <tr>
            <th>Search Console</th>
            <td>
                @if ($site['search_console'])
                    クリック {{ number_format($site['search_console']->clicks) }} / 表示回数 {{ number_format($site['search_console']->impressions) }}
                    / CTR {{ $site['search_console']->impressions > 0 ? round($site['search_console']->clicks / $site['search_console']->impressions * 100, 2) : 0 }}%
                    / 平均掲載順位 {{ $site['search_console']->position !== null ? round($site['search_console']->position, 1) : '-' }}
                @else
                    データなし
                @endif
            </td>
        </tr>
        <tr>
            <th>AdSense</th>
            <td>
                @if ($site['adsense'])
                    見積もり収益 {{ number_format($site['adsense']->earnings, 2) }} {{ $site['adsense']->currency_code }}
                    / ページビュー {{ number_format($site['adsense']->page_views) }} / 表示回数 {{ number_format($site['adsense']->impressions) }} / クリック {{ number_format($site['adsense']->clicks) }}
                    / ページRPM {{ $site['adsense']->page_views > 0 ? number_format($site['adsense']->earnings / $site['adsense']->page_views * 1000, 2) : 0 }}
                @else
                    データなし
                @endif
            </td>
        </tr>
    </table>
    </section>

    {{-- 記事ごと。表は、共通の一覧パネルと同じ見た目。見出しで並べ替え、最初は表示回数の多い順（D-183-01。以前の「並べ替え：」のリンクはなくした） --}}
    <section class="panel">
    <h2>記事ごと</h2>
    @include('partials.list.sortable-table', [
        'list'    => $articles,
        'columns' => [['heading' => '記事', 'key' => 'title'], ['heading' => '表示回数', 'key' => 'views'], ['heading' => 'クリック', 'key' => 'clicks'], ['heading' => '検索での表示回数', 'key' => 'impressions'],
            ['heading' => 'CTR', 'key' => 'ctr'], ['heading' => '平均掲載順位', 'key' => 'position'], ['heading' => '収益', 'key' => 'earnings']],
        'row'     => 'analytics.partials.article-row',
        'empty'   => 'データがありません。',
    ])
    </section>

    {{-- 記事に対応付けられなかったページ。全件を共通の一覧の表で出し、最初は GA4 の表示回数の多い順（D-183-02。以前は上位30件の箇条書き） --}}
    <section class="panel">
    <h2>記事に対応付けられなかったページ</h2>
    <p>トップページ・カテゴリのページなど、記事以外のページもここに表示されます。</p>
    @include('partials.list.sortable-table', [
        'list'    => $unresolved,
        'columns' => [['heading' => 'ページ', 'key' => 'url'], ['heading' => '表示回数（GA4）', 'key' => 'value']],
        'row'     => 'analytics.partials.unresolved-row',
    ])
    </section>

@endsection
