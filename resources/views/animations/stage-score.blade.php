{{--
    見比べる画面のカードの中：スコアの円グラフの見本（D-202）

    本番と同じ CSS・JavaScript・部品（pagespeed/gauges・partials/score-gauge）で、4つの区分の円グラフを、2つずつ2行に並べる。
    点数は見本の値（100・92・72・38。良好・改善が必要・不良の色が見えるように。DB のデータは使わない）。
    見比べる動きのほかは全て止める（html の data-anim-fixed）。
    受け取る値：$fixed（決まった設定）
--}}
@php
    $theme = app(\App\Services\ThemeService::class);
    $grades = [[90, 'good', '良好'], [50, 'mid', '改善が必要'], [-INF, 'bad', '不良']];
    $scores = array_combine(array_keys(\App\Services\PageSpeed\PageSpeedReportService::CATEGORIES), [100, 92, 72, 38]);
@endphp
<!DOCTYPE html>
<html lang="ja" data-stage data-anim-fixed='@json($fixed)'>
    <head>
        @section('title', '見本')
        @include('layouts.head')
        <style>
            html { scrollbar-width: none; }
            html::-webkit-scrollbar { display: none; }
            .stage-score { display: grid; grid-template-columns: repeat(2, 300px); gap: 24px 60px; padding: 40px 0 0 60px; }
        </style>
    </head>
    <body class="theme-{{ $theme->current() }}">
        <div class="stage-score">
            @foreach (\App\Services\PageSpeed\PageSpeedReportService::CATEGORIES as $column => $label)
                <div class="score-gauge-item">
                    @include('partials.score-gauge', ['score' => $scores[$column], 'grades' => $grades, 'decimals' => 0, 'size' => 'fluid', 'english' => \App\Services\PageSpeed\PageSpeedReportService::CATEGORY_ENGLISH[$column]])
                    <div class="score-gauge-caption"><span class="score-gauge-caption-en">{{ \App\Services\PageSpeed\PageSpeedReportService::CATEGORY_ENGLISH[$column] }}</span>{{ $label }}</div>
                </div>
            @endforeach
        </div>
    </body>
</html>
