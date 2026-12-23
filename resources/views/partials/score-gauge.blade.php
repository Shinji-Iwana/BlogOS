{{--
    点数の円グラフ（100点満点のうち何点か）。品質評価の詳細の一番上の表の左（D-79-06）と、記事の画面のページの速さ（D-78-09）で使う。
    受け取る値：
    ・$score：点数（null なら「-」）
    ・$grades（任意）：色と状態の区切り [[下限, good・mid・bad, 状態], …]（上から順に当てはめる）。
      省略時は品質評価の判定の区切り（95点以上：基準以上、90点以上：あと少し、90点未満：要改善。ScoreCalculator::verdict）
    ・$decimals（任意）：点数の小数の桁（省略時 1）／$size（任意）：大きさ（px。省略時 150。'fluid' なら、置いた枠の幅いっぱい。D-78-10）
    ・$noneLabel（任意）：点数がないときの状態（省略時「未評価」）
    ・$unit（任意）：percent なら、100点満点の点数ではなく割合（%）として出す（「/100」の代わりに「%」、輪の文字は SCORE の代わりに USAGE。トップページの DB の使用率。D-206）
    ・$english（任意）：区分の英字（例：PERFORMANCE。ironman のデータの輪に入れる。D-202）
    色はアークリアクターのコイルと同じ（good・mid・bad）。品質評価で、必須条件などで公開できないかは、表の「判定」の行で見る。
    線はアークリアクターのように、目盛りの外輪・点数の線・内側の細い輪を重ねる（D-79-07。動きは、ironman で選んだ種類のときだけ付ける。D-202）。
    点数の線は、アークリアクターのコイルのように、深い色の区切りの窓の上を、細い蛍光の線が走る（D-79-09）。
    色は CSS の color で決め、線は currentColor で引く

    ironman のテーマでは、画面「アニメーション」の「スコアの円グラフ」で選んだ種類の部品（.score-gauge-x）も置く（D-202）。
    種類（html の data-anim-score-type）ごとに出すものと動きは public/themes/ironman/css/components/score-gauge.css。
    標準（basic）は今までの形のまま。動きを止めたとき（data-anim-score="off"）は、選んだ種類の形のまま止める。
    LED の数字の数え上げは js/script.js（data-value・data-decimals）。
--}}
@php
    $acceptance = (float) config('blogos.ai.acceptance_score', 95);
    $grades ??= [[$acceptance, 'good', '基準以上'], [90.0, 'mid', 'あと少し'], [-INF, 'bad', '要改善']];
    $decimals ??= 1;
    $english ??= null;
    $size ??= 150;
    $percent = ($unit ?? null) === 'percent';
    $fluid = $size === 'fluid';
    $grade = $score === null ? [null, 'none', $noneLabel ?? '未評価'] : collect($grades)->first(fn ($grade) => $score >= $grade[0], [null, 'bad', '']);
    [$gaugeClass, $gaugeLabel] = [$grade[1], $grade[2]];
    $shown = $score !== null ? number_format($score, $decimals) : '-';
    $ratio = $score === null ? 0 : max(0, min(100, (float) $score)) / 100;
    // 点数の線（半径 46）。12時の位置から時計回りに、点数の割合だけ引く
    $circumference = 2 * M_PI * 46;
    $filled = $circumference * $ratio;
    // 点数の線の先端の光る点
    $angle = deg2rad($ratio * 360 - 90);
    $tip = ['x' => round(60 + 46 * cos($angle), 2), 'y' => round(60 + 46 * sin($angle), 2)];
    // 区切りのある点数の線は、区切りの輪を点数の線で切り抜いて描く（ページの中で重ならない id）
    $maskId = 'score-gauge-mask-' . uniqid();
    // ironman の種類ごとの部品（D-202）
    $ironman = app(\App\Services\ThemeService::class)->current() === \App\Support\Animations::THEME;
    if ($ironman) {
        // 状態の英字（上に英字・下に日本語）
        $gaugeEnglish = ['good' => 'GOOD', 'mid' => 'FAIR', 'bad' => 'POOR', 'none' => 'NO DATA'][$gaugeClass];
        $point = function (float $radius, float $degree): array {
            $rad = deg2rad($degree - 90);

            return [round(60 + $radius * cos($rad), 2), round(60 + $radius * sin($rad), 2)];
        };
        // 回路：外の輪から伸びる線（角度・曲がる向き）
        $traces = array_map(function (array $trace) use ($point) {
            [$degree, $direction] = $trace;
            [$x1, $y1] = $point(59, $degree);
            [$x2, $y2] = $point(67, $degree);

            return ['d' => "M{$x1} {$y1} L{$x2} {$y2} L" . round($x2 + $direction * 9, 2) . " {$y2}", 'x' => round($x2 + $direction * 9, 2), 'y' => $y2, 'delay' => round($degree / 200, 2)];
        }, [[28, 1], [118, -1], [205, 1], [300, -1]]);
        // LED：40個のランプのうち、点数の分だけ点ける
        $lit = $score === null ? 0 : (int) round($ratio * 40);
        $hex = $score === null ? '--' : '0x' . strtoupper(str_pad(dechex((int) round((float) $score)), 2, '0', STR_PAD_LEFT));
    }
@endphp
<figure class="score-gauge score-gauge-{{ $gaugeClass }}{{ $fluid ? ' score-gauge-fluid' : '' }}" style="{{ $fluid ? '' : '--gauge-size: ' . (int) $size . 'px;' }}" role="img" aria-label="{{ $percent ? '使用率 ' . $shown . '%' : '点数 ' . $shown . ' / 100点' }}（{{ $gaugeLabel }}）">
    <svg viewBox="0 0 120 120" width="{{ $fluid ? '100%' : (int) $size }}" height="{{ $fluid ? '100%' : (int) $size }}" aria-hidden="true">
        <defs>
            <mask id="{{ $maskId }}">
                <circle cx="60" cy="60" r="46" fill="none" stroke="#fff" stroke-width="12"
                    stroke-dasharray="{{ round($filled, 2) }} {{ round($circumference, 2) }}" transform="rotate(-90 60 60)"></circle>
            </mask>
            {{-- 区切りの窓の色：アークリアクターのコイルの窓と同じく、線の幅の真ん中が光の色、縁が深い色（透けると、白い背景で薄い色に見えるため、透けさせない） --}}
            <radialGradient id="{{ $maskId }}-window" gradientUnits="userSpaceOnUse" cx="60" cy="60" r="51">
                <stop offset="0.8" style="stop-color: var(--gauge-deep)"></stop>
                <stop offset="0.9" style="stop-color: currentColor"></stop>
                <stop offset="1" style="stop-color: var(--gauge-deep)"></stop>
            </radialGradient>
            {{-- 蛍光の線：コイルの電気の線と同じく、ぼかした光を線に重ねる（components/reactor の neon と同じ作り） --}}
            <filter id="{{ $maskId }}-neon" x="-20%" y="-20%" width="140%" height="140%">
                <feGaussianBlur stdDeviation="1.2" result="blur"></feGaussianBlur>
                <feMerge><feMergeNode in="blur"></feMergeNode><feMergeNode in="SourceGraphic"></feMergeNode></feMerge>
            </filter>
            @if ($ironman)
                {{-- データの輪：文字を並べる円（半径 31） --}}
                <path id="{{ $maskId }}-ring" d="M60 29a31 31 0 1 1 -0.01 0"></path>
            @endif
        </defs>

        {{-- 外輪：細い輪と、60本の目盛り（10点ごとに長い目盛り） --}}
        <g class="score-gauge-outer">
            <circle class="score-gauge-faint" cx="60" cy="60" r="58" fill="none" stroke="currentColor" stroke-width="0.6"></circle>
            <circle class="score-gauge-faint score-gauge-minor" cx="60" cy="60" r="55" fill="none" stroke="currentColor" stroke-width="2.4"
                stroke-dasharray="0.5 {{ round(2 * M_PI * 55 / 60 - 0.5, 3) }}" transform="rotate(-90 60 60)"></circle>
            <circle class="score-gauge-dim" cx="60" cy="60" r="54.4" fill="none" stroke="currentColor" stroke-width="3.6"
                stroke-dasharray="0.8 {{ round(2 * M_PI * 54.4 / 10 - 0.8, 3) }}" transform="rotate(-90.4 60 60)"></circle>
        </g>

        {{-- 点数の線：下地の区切りの輪（暗い）と、点数の分だけのコイルの窓（深い色の窓の上を、細い蛍光の線が走る。D-79-09） --}}
        <g class="score-gauge-arc">
            <circle class="score-gauge-track" cx="60" cy="60" r="46" fill="none" stroke="currentColor" stroke-width="9"
                stroke-dasharray="4.2 1.4"></circle>
            @if ($filled > 0)
                <g mask="url(#{{ $maskId }})">
                    <circle class="score-gauge-value" cx="60" cy="60" r="46" fill="none" stroke="url(#{{ $maskId }}-window)" stroke-width="9"
                        stroke-dasharray="4.2 1.4"></circle>
                    <g class="score-gauge-neon" fill="none" stroke="currentColor" filter="url(#{{ $maskId }}-neon)">
                        <circle cx="60" cy="60" r="50.2" stroke-width="0.9"></circle>
                        <circle cx="60" cy="60" r="46" stroke-width="0.7" stroke-dasharray="4.2 1.4"></circle>
                        <circle cx="60" cy="60" r="41.8" stroke-width="0.9"></circle>
                    </g>
                    @if ($ironman)
                        {{-- 回路：点数の線の上を走る光の粒 --}}
                        <circle class="score-gauge-x score-gauge-x-circuit score-gauge-pulse" cx="60" cy="60" r="46" fill="none" stroke-width="9"
                            stroke-dasharray="7 {{ round($circumference - 7, 2) }}" transform="rotate(-90 60 60)" filter="url(#{{ $maskId }}-neon)"></circle>
                    @endif
                </g>
                <circle class="score-gauge-tip" cx="{{ $tip['x'] }}" cy="{{ $tip['y'] }}" r="1.8" fill="currentColor" filter="url(#{{ $maskId }}-neon)"></circle>
            @endif
        </g>

        {{-- 内側：細い輪と、細かい点線の輪 --}}
        <circle class="score-gauge-dim" cx="60" cy="60" r="38.5" fill="none" stroke="currentColor" stroke-width="0.8"></circle>
        <circle class="score-gauge-faint" cx="60" cy="60" r="36" fill="none" stroke="currentColor" stroke-width="0.6" stroke-dasharray="1 2"></circle>

        @if ($ironman)
            {{-- 回路：外の輪から伸びる線と、先の点 --}}
            <g class="score-gauge-x score-gauge-x-circuit">
                @foreach ($traces as $trace)
                    <path d="{{ $trace['d'] }}" fill="none" stroke="currentColor" stroke-width="0.6" opacity="0.55"></path>
                    <path class="score-gauge-flow" d="{{ $trace['d'] }}" fill="none" stroke-width="0.9"></path>
                    <circle class="score-gauge-node" cx="{{ $trace['x'] }}" cy="{{ $trace['y'] }}" r="1.3" fill="currentColor" style="animation-delay: {{ $trace['delay'] }}s"></circle>
                @endforeach
            </g>
            {{-- ホログラム：回る外の輪と内の輪 --}}
            <g class="score-gauge-x score-gauge-x-holo">
                <circle class="score-gauge-orbit" cx="60" cy="60" r="62" fill="none" stroke="currentColor" stroke-width="0.8" stroke-dasharray="18 10 4 10" opacity="0.6"></circle>
                <circle class="score-gauge-orbit-back" cx="60" cy="60" r="33" fill="none" stroke="currentColor" stroke-width="0.6" stroke-dasharray="10 6" opacity="0.45"></circle>
            </g>
            {{-- 照準：十字の目盛り --}}
            <g class="score-gauge-x score-gauge-x-aim">
                <path d="M60 18v5M60 97v5M18 60h5M97 60h5" stroke="currentColor" stroke-width="0.8" opacity="0.6"></path>
            </g>
            {{-- LED：40個のランプ（点数の線の代わり） --}}
            <g class="score-gauge-x score-gauge-x-led" filter="url(#{{ $maskId }}-neon)">
                @for ($i = 0; $i < 40; $i++)
                    <rect class="score-gauge-cell{{ $i < $lit ? ' is-on' : '' }}{{ $i === $lit - 1 ? ' is-last' : '' }}" x="58.2" y="9" width="3.6" height="9" rx="0.6"
                        transform="rotate({{ $i * 9 + 4.5 }} 60 60)" @if ($i < $lit) style="animation-delay: {{ number_format($i * 0.025, 3) }}s" @endif></rect>
                @endfor
            </g>
            {{-- データの輪：回る文字の輪と、逆向きに回る弧 --}}
            <g class="score-gauge-x score-gauge-x-data">
                <g class="score-gauge-textring"><text><textPath href="#{{ $maskId }}-ring">@for ($repeat = 0; $repeat < ($english ? 2 : 3); $repeat++){{ $english ? $english . ' ◆ ' : '' }}{{ $percent ? 'USAGE' : 'SCORE' }} {{ $shown }} ◆ {{ $gaugeEnglish }} ◆ @endfor</textPath></text></g>
                <circle class="score-gauge-arc1" cx="60" cy="60" r="62" fill="none" stroke="currentColor" stroke-width="1.4" stroke-dasharray="30 360" opacity="0.8"></circle>
                <circle class="score-gauge-arc2" cx="60" cy="60" r="64.5" fill="none" stroke="currentColor" stroke-width="0.7" stroke-dasharray="12 60" opacity="0.55"></circle>
            </g>
        @endif
    </svg>
    @if ($ironman)
        {{-- ホログラムの走査線・照準のレーダーの光と四隅のかぎ --}}
        <span class="score-gauge-x score-gauge-x-holo score-gauge-scan"></span>
        <span class="score-gauge-x score-gauge-x-aim score-gauge-sweep"></span>
        <span class="score-gauge-x score-gauge-x-aim score-gauge-corners"><i></i><i></i><i></i><i></i></span>
    @endif
    <figcaption>
        <span class="score-gauge-number"@if ($ironman && $score !== null) data-value="{{ (float) $score }}" data-decimals="{{ (int) $decimals }}"@endif>{{ $shown }}</span>
        @if (! $percent || $score !== null)
            <span class="score-gauge-max">{{ $percent ? '%' : '/100' }}</span>
        @endif
        @if ($ironman)
            <span class="score-gauge-english">{{ $gaugeEnglish }}</span>
        @endif
        <span class="score-gauge-label">{{ $gaugeLabel }}</span>
        @if ($ironman)
            <span class="score-gauge-x score-gauge-x-led score-gauge-hex">{{ $hex }}</span>
        @endif
    </figcaption>
</figure>
