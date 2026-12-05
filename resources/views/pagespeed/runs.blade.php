{{--
    PageSpeed Insightsとの同期履歴（pagespeed_runs。メニューの「履歴 → PageSpeed Insightsとの同期履歴」。D-78）

    選択中のブログの、記事とトップページを PageSpeed Insights で測った記録（1つの URL を、携帯かデスクトップで1回測ったごとに1行）。
    合格しなかった診断の項目は、たたんで出す。
--}}

@extends('layouts.app')

@section('content')

    <h1>PageSpeed Insightsとの同期履歴 @include('partials.tip', ['tip' => "選択中のブログの記事とトップページを、PageSpeed Insights で測った記録です（定期実行で毎週。メニューの「設定 → 即時実行」からも測れます）。\n点数（0〜100）は、パフォーマンス・ユーザー補助・おすすめの方法・SEO の4つの区分です。試しに開いた値は、測るたびに数点ぶれます。\n実際の利用者の値は、Chrome の利用者の記録（直近28日の75パーセンタイル）で、アクセスが少ない記事にはありません。"])</h1>


    @unless ($configured)
        <p class="text-error">PageSpeed Insights の APIキーが設定されていません（.env の GOOGLE_PAGESPEED_API_KEY）。設定するまで測りません。</p>
    @endunless

    @include('partials.history-last', ['label' => '最後の測定', 'at' => $latest?->started_at, 'result' => $latest ? $latest->strategyLabel() . ' / ' . $latest->statusLabel() : null])

    {{-- 条件パネル・一覧パネルは、表示項目の設定で決める（一覧パネルの設定（歯車）のアイコン。D-153。docs/BLOGOS_UI.md 3-9） --}}
    @include('partials.flash')
    @include('partials.list.filter-panel', ['list' => $list])
    @include('partials.list.list-panel', ['list' => $list, 'title' => '測定の記録'])

@endsection
