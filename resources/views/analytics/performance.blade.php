{{--
    記事の実績と次にやること（品質評価の第4層。D-47 S4）
--}}

@extends('layouts.app')

@section('content')

    <h1>記事の実績と次にやること</h1>

    <p><a href="{{ route('analytics.index') }}">分析</a> / <a href="{{ route('google.index-status') }}">インデックスの登録状態</a> / <a href="{{ route('ai.batches.index') }}">AIまとめて実行履歴</a></p>

    @include('partials.flash')

    @if ($period === null)
        <p>Google のデータがまだありません。メニューの「設定 → Google」で対応先を選ぶと、毎日の定期実行で取得します（すぐ取得するときは、メニューの「設定 → 定期実行」の「Googleとの同期」の「即時実行」）。</p>
    @else
        <p class="text-muted">
            Search Console・GA4 の数字（{{ $period['from']->toDateString() }}〜{{ $period['to']->toDateString() }}。前の期間 {{ $period['previous_from']->toDateString() }}〜{{ $period['previous_to']->toDateString() }} と比べる）と、品質評価を並べ、決まった規則で次にやることを出します。
            実績は点数にしません。クリック率の目安は、掲載順位ごとの一般的な傾向から置いたもので{{ \App\Support\NumUnit::html('（例：1位 28%・3位 11%・10位 2.5%）') }}、その半分より低いと「クリック率が低い」とします。
            表示回数が少ない記事のクリック率は、たまたまの差が大きいため判断しません（{{ \App\Services\Google\ArticlePerformanceService::MIN_IMPRESSIONS }}回以上だけ）。
        </p>
        <p>
            期間：
            @foreach ([28, 90] as $option)
                <a href="{{ route('analytics.performance', ['days' => $option, 'action' => $action] + $sortQuery) }}">@if ($days === $option)<strong>{{ $option }}日</strong>@else{{ $option }}日@endif</a>@if (! $loop->last) / @endif
            @endforeach
        </p>
        <p class="text-muted">
            アフィリエイトのクリック：期間の合計 {{ number_format($affiliateTotal) }}回。GA4 の拡張計測（離脱クリック）で記録した、アフィリエイトのリンク（もしも・Udemy・楽天・Amazon）が押された回数です（購入された数ではありません。この数は、2026年11月20日の更新の後に Google から取り込んだ日の分だけです）。
            一覧の「クリック率」の下の（）は掲載順位ごとのクリック率の目安、「アフィリエイト」はアフィリエイトのクリック（下はページビューに対する割合）、「品質評価」の下の2つの数は、検索結果で選ばれるか / 検索意図の点の割合です。
        </p>

        <table class="data" style="margin-bottom:12px;">
            <thead><tr><th>次にやること</th><th>記事</th><th>やり方</th></tr></thead>
            <tbody>
                @foreach ($actions as $key => $definition)
                    <tr @if ($action === $key) class="row-current" @endif>
                        <td><a href="{{ route('analytics.performance', ['days' => $days, 'action' => $key] + $sortQuery) }}">{{ $definition['label'] }}</a></td>
                        <td>{{ $counts[$key] }}件</td>
                        <td class="text-muted">{{ $definition['advice'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($action)<p><a href="{{ route('analytics.performance', ['days' => $days] + $sortQuery) }}">絞り込みを外す</a></p>@endif

        {{-- 一覧のパネル（全○件・表・ページ送りをパネルの中に置く。D-142-01。共通の表（見出しでの並べ替え。最初は次にやることがある順（↑）。以前の「並び順」のリンクは、アフィリエイトのクリックの見出しで並べ替える）。D-193-07。BLOGOS_UI 3-8） --}}
        <section class="panel">
        @include('partials.panel-title', ['title' => '一覧'])
        @include('partials.list.sortable-table', [
            'list'    => $rows,
            'columns' => [['heading' => '記事', 'key' => 'title'], ['heading' => 'インデックス', 'key' => 'index'], ['heading' => '表示回数', 'key' => 'impressions'], ['heading' => 'クリック', 'key' => 'clicks'],
                ['heading' => 'クリック率', 'key' => 'ctr'], ['heading' => '平均順位', 'key' => 'position'], ['heading' => 'ページビュー', 'key' => 'views'], ['heading' => 'エンゲージ率', 'key' => 'engagement'],
                ['heading' => 'アフィリエイト', 'key' => 'affiliate'], ['heading' => '品質評価', 'key' => 'evaluation'], ['heading' => '次にやること', 'key' => 'actions']],
            'row'     => 'analytics.partials.performance-row',
            'rowWith' => ['actions' => $actions],
        ])
        </section>
    @endif

@endsection
