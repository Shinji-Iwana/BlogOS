{{--
    動きを種類ごとに並べて見比べる画面（D-198）：「右パネルの開き方」「右パネルを開いたときのアークリアクター」「右パネルの中で画面を移るときの動き」「ロード中の表示」（D-201）「ポップアップの開き方」

    画面「アニメーション」の、それぞれの編集から、別のタブで開く。カードの中は、縮めたトップページ（animations/stage。iframe）で、
    本番と同じ CSS・JavaScript で、実際と同じ速さで動かす。開く・閉じるを繰り返すのは public/js/animation-compare.js（全部のカードをそろえて動かす）。
    画面そのものの動きは、重くしないよう全て止める（html の data-anim-fixed）。
    受け取る値：$key・$screen（App\Support\Animations::SCREENS）
--}}

@extends('layouts.app')

@section('html-attributes')
data-anim-fixed='@json(\App\Support\Animations::still())'
@endsection

@section('content')

    <h1>{{ $screen['title'] }} @include('partials.tip', ['tip' => $screen['about'] . "\n実際と同じ速さで動かして、繰り返します（種類の名前を押すと、秒数が出ます）。\nアニメーションの設定で無効にしていても、この画面では動かします。"])</h1>

    <section class="panel">
        <h2>種類ごとの動き</h2>
        <div class="animation-compare" data-view="{{ implode(',', $screen['view']) }}" data-cycle="{{ $screen['cycle'] }}">
            @foreach ($screen['kinds'] as $kind => $values)
                @php
                    [$name, $description] = \App\Support\Animations::kind($key, $kind);
                @endphp
                <figure class="animation-compare-item" data-kind="{{ $kind }}">
                    <div class="animation-compare-stage"><iframe title="{{ $name }}の見本" tabindex="-1" width="1440" height="900" src="{{ route('animations.stage', [$key, $kind]) }}"></iframe></div>
                    @include('animations.partials.kind', ['labels' => $screen['labels']])
                </figure>
            @endforeach
        </div>
    </section>

    <style>
        .animation-compare { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 32px 24px; }
        .animation-compare-item { margin: 0; min-width: 0; }
        .animation-compare-stage { position: relative; aspect-ratio: {{ $screen['view'][2] }} / {{ $screen['view'][3] }}; overflow: hidden; background: #050b14; border-radius: 4px; }
        .animation-compare-stage iframe { position: absolute; left: 0; top: 0; border: 0; transform-origin: 0 0; pointer-events: none; opacity: 0; transition: opacity .3s ease; }
        .animation-compare-stage.is-ready iframe { opacity: 1; }
        @media (max-width: 900px) { .animation-compare { grid-template-columns: minmax(0, 1fr); } }
    </style>
    <script src="{{ asset('js/animation-compare.js') }}?v={{ @filemtime(public_path('js/animation-compare.js')) }}" defer></script>

@endsection
