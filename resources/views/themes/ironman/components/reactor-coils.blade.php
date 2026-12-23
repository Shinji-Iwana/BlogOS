{{--
    アークリアクターの8個のコイル（components/reactor から読み込む。D-49-06）
    8個は 45°ごとに置き、22.5°ずらす（真上から 45°ごとの8つの固定フレームの間に来るように。D-203）

    中心 200,200・半径 103〜148 に描く。外側のコイルと、コアの背面のコイル（形 2。電気は外側と逆向きに流れる）で同じものを使う。
    部品の形と色は、components/reactor の <defs>（$rid）を使う。

    受け取る値（任意）：
    ・$coilPart：描く部分（D-73-01。アークリアクターを重ねた SVG に分けて描くため）
        all（省略時）：全部（コアの背面のコイル）
        under：土台の円と金属の板（動かない）／lights：窓の奥の光（脈打つ）／base：うっすら光る電気の線／
        spark-a・spark-b：流れる電気（短い光・長い光）／glass：窓のガラスの筒の中を流れる光と、筒の映り込み（D-206-02）／over：窓のガラス・棒・留め金・ねじ・支え（動かない）
      all のときは、電気のまとまり（g）に脈打ちの class を付ける。分けて描くときは、外側の SVG に付ける（components/reactor）
--}}
@php
    $coilPart = $coilPart ?? 'all';
    $coilAll = $coilPart === 'all';
@endphp
@if ($coilAll || $coilPart === 'under')
    <circle cx="200" cy="200" r="125.5" fill="none" stroke="#04070a" stroke-width="45"/>
    {{-- 金属の土台の板・一段高い縁・くぼみ（動かない） --}}
    <g class="reactor-coil-frames">
        @foreach (range(0, 7) as $i)
            <use href="#{{ $rid }}-coil-frame" fill="url(#{{ $rid }}-chrome-part)" stroke="#020304" stroke-width="1" transform="rotate({{ 22.5 + $i * 45 }} 200 200)"/>
            <use href="#{{ $rid }}-coil-rim" fill="none" stroke="url(#{{ $rid }}-chrome-a)" stroke-width="1.6" transform="rotate({{ 22.5 + $i * 45 }} 200 200)"/>
            <use href="#{{ $rid }}-coil-recess" fill="#04070a" stroke="#000" stroke-width="0.8" transform="rotate({{ 22.5 + $i * 45 }} 200 200)"/>
        @endforeach
    </g>
@endif
@if ($coilAll || $coilPart === 'lights')
    {{-- 窓の奥の光（脈打つ） --}}
    <g class="reactor-coil-lights">
        @foreach (range(0, 7) as $i)
            <use href="#{{ $rid }}-coil-window" fill="url(#{{ $rid }}-coil-glow)" transform="rotate({{ 22.5 + $i * 45 }} 200 200)" style="animation-delay: -{{ $i * 0.4 }}s"/>
        @endforeach
    </g>
@endif
{{-- 電気の線：うっすら光る線の上を、短い光（火花）と長い光が流れる --}}
@if ($coilAll || $coilPart === 'base')
    <g @if ($coilAll) class="reactor-coil-base" @endif fill="none">
        @foreach (range(0, 7) as $i)
            <use href="#{{ $rid }}-coil-lines" transform="rotate({{ 22.5 + $i * 45 }} 200 200)"/>
        @endforeach
    </g>
@endif
@if ($coilAll || $coilPart === 'spark-a')
    <g @if ($coilAll) class="reactor-coil-spark-a" @endif fill="none">
        @foreach (range(0, 7) as $i)
            <use href="#{{ $rid }}-coil-lines" filter="url(#{{ $rid }}-neon)" transform="rotate({{ 22.5 + $i * 45 }} 200 200)" style="animation-delay: -{{ round($i * 0.37, 2) }}s"/>
        @endforeach
    </g>
@endif
@if ($coilAll || $coilPart === 'spark-b')
    <g @if ($coilAll) class="reactor-coil-spark-b" @endif fill="none">
        @foreach (range(0, 7) as $i)
            <use href="#{{ $rid }}-coil-lines" filter="url(#{{ $rid }}-neon)" transform="rotate({{ 22.5 + $i * 45 }} 200 200)" style="animation-delay: -{{ round($i * 0.61, 2) }}s"/>
        @endforeach
    </g>
@endif
@if ($coilAll || $coilPart === 'glass')
    {{-- 窓のガラスの筒（D-206-02）：窓の形で切った中を、ぼかした光の帯（reactor-glass-plasma）と光の粒（reactor-glass-bubble。3列）が流れ、
         上に筒の映り込みと、外と内の縁の光（reactor-glass-glint）を重ねる。コアの背面のコイル（all）は、外側と逆向きに流す（animation/reactor.css） --}}
    <g class="reactor-coil-glass">
        @foreach (range(0, 7) as $i)
            <g transform="rotate({{ 22.5 + $i * 45 }} 200 200)">
                <g clip-path="url(#{{ $rid }}-glass-window)">
                    <path class="reactor-glass-plasma" d="{{ $arc(125.5, -20, 20) }}" filter="url(#{{ $rid }}-glass-soft)" style="animation-delay: -{{ round($i * 0.33, 2) }}s"/>
                    <path class="reactor-glass-bubble reactor-glass-bubble-1" d="{{ $arc(118.5, -20, 20) }}" style="animation-delay: -{{ round($i * 0.11, 2) }}s"/>
                    <path class="reactor-glass-bubble reactor-glass-bubble-2" d="{{ $arc(126.5, -20, 20) }}" style="animation-delay: -{{ round($i * 0.17, 2) }}s"/>
                    <path class="reactor-glass-bubble reactor-glass-bubble-3" d="{{ $arc(133.5, -20, 20) }}" style="animation-delay: -{{ round($i * 0.13, 2) }}s"/>
                </g>
                <use href="#{{ $rid }}-coil-window" fill="url(#{{ $rid }}-glass-tube)"/>
                <path class="reactor-glass-glint" d="{{ $arc(136.6, -12.5, 7) }}"/>
                <path class="reactor-glass-glint reactor-glass-glint-in" d="{{ $arc(114.6, -4, 11.5) }}"/>
            </g>
        @endforeach
    </g>
@endif
@if ($coilAll || $coilPart === 'over')
    {{-- 窓のガラス・上下の棒・左右の留め金・ねじ --}}
    <g>
        @foreach (range(0, 7) as $i)
            <use href="#{{ $rid }}-coil-shine" fill="none" stroke="#ffffff" stroke-opacity="0.35" stroke-width="0.8" transform="rotate({{ 22.5 + $i * 45 }} 200 200)"/>
            <use href="#{{ $rid }}-coil-rails" fill="url(#{{ $rid }}-chrome-part)" stroke="#020304" stroke-width="0.6" transform="rotate({{ 22.5 + $i * 45 }} 200 200)"/>
            <use href="#{{ $rid }}-coil-clamps" fill="url(#{{ $rid }}-chrome-d)" stroke="#020304" stroke-width="0.6" transform="rotate({{ 22.5 + $i * 45 }} 200 200)"/>
            <use href="#{{ $rid }}-coil-screws" fill="url(#{{ $rid }}-chrome-a)" stroke="#020304" stroke-width="0.5" transform="rotate({{ 22.5 + $i * 45 }} 200 200)"/>
        @endforeach
    </g>
    {{-- コイルの間の金属の支え --}}
    <g>
        @foreach (range(0, 7) as $i)
            <use href="#{{ $rid }}-spoke" fill="url(#{{ $rid }}-chrome-part)" stroke="#020304" stroke-width="0.8" transform="rotate({{ 22.5 + $i * 45 }} 200 200)"/>
            <use href="#{{ $rid }}-spoke-groove" stroke="#020304" stroke-width="1" transform="rotate({{ 22.5 + $i * 45 }} 200 200)"/>
        @endforeach
    </g>
@endif
