{{--
    画面「AI稼働状況の画像の動き」（D-198）：ironman のトップページの、AI稼働状況の画像の動きを、種類ごとに並べて見比べる。

    画面「アニメーション」の「AI稼働状況の画像」の編集から、別のタブで開く。役のパネルは、トップページ（themes/ironman/components/ai-crew）と同じ形・CSS。
    画面そのものの動きは全て止め（html の data-anim-fixed）、種類は、パネルのまとまりごとの data-fx-crew で付ける（css/components/crew.css）。
    役の割り当て：8つの種類 × 4つで、8つの役がちょうど4回ずつ出る（同じ種類の中では重ならない。並びはトップページと同じ順）。4つのうち1つは休憩中（どの役も1回ずつ休憩する）。
    受け取る値：$key・$screen（App\Support\Animations::SCREENS）
--}}

@extends('layouts.app')

@section('html-attributes')
data-anim-fixed='@json(\App\Support\Animations::still())'
@endsection

@section('content')

    @php
        $theme = app(\App\Services\ThemeService::class);
        $members = \App\Services\Dashboard\AiCrewService::MEMBERS;
        $roles = array_keys($members);
        $assign = function (int $index) use ($roles): array {
            $picked = [];
            foreach ([0, 3, 5, 6] as $offset) {
                $picked[($index + $offset) % count($roles)] = $offset === 3;
            }
            ksort($picked);

            return $picked;
        };
    @endphp

    <h1>{{ $screen['title'] }} @include('partials.tip', ['tip' => $screen['about'] . "\nアニメーションの設定で無効にしていても、この画面では動かします。"])</h1>

    <section class="panel">
        <h2>種類ごとの動き</h2>
        <div class="crew-compare">
            @foreach ($screen['kinds'] as $kind => $values)
                @php
                    [$name, $description] = \App\Support\Animations::kind($key, $kind);
                    $cast = $assign($loop->index);
                @endphp
                <figure class="crew-compare-item">
                    <div class="crew-compare-stage">
                        <div class="crew-compare-grid" data-fx-crew="{{ $kind }}">
                            @foreach ($cast as $index => $rest)
                                @php
                                    $role = $roles[$index];
                                @endphp
                                <section class="hud-panel hud-crew-panel" data-crew="{{ $role }}" data-crew-state="{{ $rest ? 'rest' : 'running' }}">
                                    <header class="hud-panel-head">
                                        <span class="hud-panel-code">{{ $members[$role]['code'] }}</span>
                                        <span class="hud-panel-label">{{ $members[$role]['label'] }}</span>
                                    </header>
                                    <div class="hud-crew-figure"><img alt="" src="{{ $theme->assetUrl('images/crew/' . ($rest ? 'rest' : $role) . '.png') }}"></div>
                                    <p class="hud-crew-state">{{ $rest ? '休憩中' : $members[$role]['doing'] }}</p>
                                </section>
                            @endforeach
                        </div>
                    </div>
                    @include('animations.partials.kind', ['labels' => $screen['labels']])
                </figure>
            @endforeach
        </div>
    </section>

    <style>
        .crew-compare { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 32px 24px; }
        .crew-compare-item { margin: 0; min-width: 0; }
        .crew-compare-stage { padding: 14px; background: #050b14; border-radius: 4px; }
        .crew-compare-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
        .crew-compare .animation-kind th { width: 9em; }
        /* 画像の動きを見比べる画面なので、パネルの枠の電気は出さない（重くしないためにも） */
        .crew-compare .hud-panel-flow { display: none !important; }
        @media (max-width: 900px) { .crew-compare { grid-template-columns: minmax(0, 1fr); } }
        @media (max-width: 640px) { .crew-compare-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    </style>

@endsection
