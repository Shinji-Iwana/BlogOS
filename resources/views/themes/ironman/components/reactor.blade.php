{{--
    アークリアクター（ironman テーマ。D-49-06・D-203）

    D-203 で変えたところ：コイルを8個（45°ごと）にし、8つの固定フレームで、外の細い線の輪・鋼の外枠・コイルの輪を留める。
    鋼の外枠の金属の輪は、2層目に2本（151・160.5）、3層目に2本（179・197）にする。光る線（HUD の輪）は、2層目と3層目の間に2本、3層目の2本の間に3本通す。
    ▽を大きくし（外 104・内 58。形 2 の細い三角の枠はまとめた）、各辺の光る帯をまたいで外と内の金属をつなぐ機械を2つずつ置く。

    参考画像（public/themes/ironman/images/arc-reactor.png）を基準に、SVG で描く。
    ・金属：黒に近い鏡面の金属。鋭い白い映り込みと、コアの青い光の映り込みで金属に見せる
    ・外から：段になった鋼の外枠（継ぎ目・ボルトつき）→ 8個のコイル（土台の板・縁・棒・留め金・ねじと支え。
      窓の中を、外枠の HUD と同じ蛍光色の電気が流れる）
      → コアを囲む金属の輪 → 金属で縁取った三角のコア → 金属の輪で囲んだ中心の光 → 前面のガラス
    ・金属は動かさない。動くのは、光の脈打ち・コイルの電気の流れ・周りの HUD の円の回転だけ
    ・色は css/reactor/reactor.css の変数（--reactor-*）で決め、data-state で状態の色に変える

    受け取る値（任意）：
    ・$reactorState：normal（青）／warning（金）／critical（赤）。省略時は normal
    ・$reactorBusy：true なら AI の実行中の動きにする（D-76。HUD の円を速く回し、脈打たずに光らせる）
    ・$reactorStatusUrl：画面を開いている間、状態を読む先（api.reactor.status。トップページだけ。js/script.js が 10秒ごとに読む）
    ・$reactorPreview：画面「アークリアクターの動き」で見比べるための表示。$reactorScene（drawer）・$reactorVoice（listening・thinking・speaking）で、
      その状態の動きにする（画面の状態から写さない。アニメーションの設定でも止めない）
    ・$reactorVariant：形。1＝基本、2＝コアの外側の三角の金属と、コアの背面のコイル（金属は動かさず、電気を外側と逆向きに流す）を足した形。
      省略時は config/themes.php の ironman の reactor_variant
--}}
@php
    // SVG の部品の名前（id）を、リアクターごとに変える（同じ画面に2つ以上置いても、色が混ざらないように）
    $rid = 'reactor-' . \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6));
    $variant = (int) ($reactorVariant ?? config('themes.themes.ironman.reactor_variant', 1));

    // 中心（200,200）からの角度（真上が0°・時計回り）と半径で、座標を求める
    $pt = fn (float $r, float $deg) => sprintf('%.2f,%.2f', 200 + $r * sin(deg2rad($deg)), 200 - $r * cos(deg2rad($deg)));
    // 円弧（$from°→$to°、時計回り）
    $arc = fn (float $r, float $from, float $to) => 'M' . $pt($r, $from) . ' A' . $r . ',' . $r . ' 0 ' . (($to - $from) > 180 ? 1 : 0) . ' 1 ' . $pt($r, $to);
    // 扇形の帯（半径 $r1〜$r2、角度 $from°〜$to°）
    $sector = fn (float $r1, float $r2, float $from, float $to) => 'M' . $pt($r2, $from) . ' A' . $r2 . ',' . $r2 . ' 0 0 1 ' . $pt($r2, $to)
        . ' L' . $pt($r1, $to) . ' A' . $r1 . ',' . $r1 . ' 0 0 0 ' . $pt($r1, $from) . ' Z';
    // 小さな円（ねじ。半径 $r・角度 $deg の位置に、大きさ $size）
    $dot = fn (float $r, float $deg, float $size) => sprintf('<circle cx="%.2f" cy="%.2f" r="%s"/>', 200 + $r * sin(deg2rad($deg)), 200 - $r * cos(deg2rad($deg)), $size);
    // 正三角形（下向き。中心から頂点までの距離 $r）。角は C 面取りする（各頂点から、辺の長さの $chamfer の位置で斜めに切る）
    $chamfer = 0.085;
    $triangle = function (float $r) use ($chamfer) {
        $corners = array_map(fn ($deg) => [200 + $r * sin(deg2rad($deg)), 200 - $r * cos(deg2rad($deg))], [180, 300, 60]);
        $points = [];
        foreach ($corners as $i => [$x, $y]) {
            [$px, $py] = $corners[($i + 2) % 3];
            [$nx, $ny] = $corners[($i + 1) % 3];
            $points[] = sprintf('%.2f,%.2f', $x + ($px - $x) * $chamfer, $y + ($py - $y) * $chamfer);
            $points[] = sprintf('%.2f,%.2f', $x + ($nx - $x) * $chamfer, $y + ($ny - $y) * $chamfer);
        }

        return 'M' . implode(' L', $points) . ' Z';
    };
@endphp
{{--
    重ねた SVG（D-73-01）：
    1枚の SVG の中で一部が動くと、ブラウザは SVG 全体（にじみの計算を含む）を描き直す。そのため、同じ大きさの SVG（.reactor-layer）を
    下から順に重ね、動かない金属は動く部分の上下に分けて置き、回転・脈打ちは重ねた SVG そのものに付ける（ブラウザが描き直さずに動かせる）。
    描く中身・色・重なりの順は、1枚のときと同じ。部品（<defs>）は、一番下の .reactor-svg に置き、ほかの SVG からも使う。
    描き直しが残るのは、線の模様が流れるコイルの電気と、コイルの窓の光（コイルごとにずらして脈打つ）と、形 2 のコアの背面のコイル
--}}
<div class="reactor" data-state="{{ $reactorState ?? 'normal' }}" @if ($reactorBusy ?? false) data-busy="1" @endif @if (! empty($reactorStatusUrl)) data-status-url="{{ $reactorStatusUrl }}" @endif @if ($reactorPreview ?? false) data-preview="1" @if (! empty($reactorScene)) data-scene="{{ $reactorScene }}" @endif @if (! empty($reactorVoice)) data-voice="{{ $reactorVoice }}" @endif @endif role="img" aria-label="アークリアクター">
    <svg class="reactor-layer reactor-svg" viewBox="0 0 400 400" aria-hidden="true">

        <defs>
            {{-- 鏡面の金属：暗い地に、鋭い白い映り込みの帯。輪ごとに向きを変え、映り込みがそろわないようにする --}}
            @foreach (['a' => 0, 'b' => 70, 'c' => 150, 'd' => 230, 'e' => 310] as $key => $angle)
                <linearGradient id="{{ $rid }}-chrome-{{ $key }}" x1="0" y1="0" x2="1" y2="1" gradientTransform="rotate({{ $angle }} 0.5 0.5)">
                    <stop offset="0" stop-color="#0a0c0f"/>
                    <stop offset="0.16" stop-color="#2b3238"/>
                    <stop offset="0.2" stop-color="#eef3f6"/>
                    <stop offset="0.24" stop-color="#3a4249"/>
                    <stop offset="0.46" stop-color="#0c0f12"/>
                    <stop offset="0.62" stop-color="#1d2329"/>
                    <stop offset="0.7" stop-color="#a7b3bd"/>
                    <stop offset="0.73" stop-color="#1b2025"/>
                    <stop offset="1" stop-color="#050607"/>
                </linearGradient>
            @endforeach
            {{-- コイルの枠・支えの金属（少し明るい暗色の鏡面） --}}
            <linearGradient id="{{ $rid }}-chrome-part" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#c9d2d9"/>
                <stop offset="0.12" stop-color="#4a535c"/>
                <stop offset="0.5" stop-color="#151a1f"/>
                <stop offset="0.85" stop-color="#2c333a"/>
                <stop offset="1" stop-color="#8994a0"/>
            </linearGradient>

            {{-- 光（状態の色。--reactor-* を使う） --}}
            <radialGradient id="{{ $rid }}-halo" r="0.5">
                <stop offset="0.72" style="stop-color: var(--reactor-glow); stop-opacity: 0"/>
                <stop offset="0.86" style="stop-color: var(--reactor-glow); stop-opacity: 0.2"/>
                <stop offset="1" style="stop-color: var(--reactor-glow); stop-opacity: 0"/>
            </radialGradient>
            <radialGradient id="{{ $rid }}-well" r="0.5">
                <stop offset="0" style="stop-color: var(--reactor-deep)"/>
                <stop offset="0.8" stop-color="#050c14"/>
                <stop offset="1" stop-color="#010305"/>
            </radialGradient>
            <radialGradient id="{{ $rid }}-core-glow" r="0.5">
                <stop offset="0" style="stop-color: var(--reactor-bright); stop-opacity: 0.7"/>
                <stop offset="0.35" style="stop-color: var(--reactor-glow); stop-opacity: 0.35"/>
                <stop offset="1" style="stop-color: var(--reactor-glow); stop-opacity: 0"/>
            </radialGradient>
            {{-- コイルの窓の奥（暗い光。流れる電気の線を目立たせる） --}}
            <radialGradient id="{{ $rid }}-coil-glow" cx="0.5" cy="0.5" r="0.7">
                <stop offset="0" style="stop-color: var(--reactor-glow); stop-opacity: 0.28"/>
                <stop offset="1" style="stop-color: var(--reactor-deep); stop-opacity: 0.9"/>
            </radialGradient>
            <linearGradient id="{{ $rid }}-tri" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" style="stop-color: var(--reactor-glow)"/>
                <stop offset="0.55" style="stop-color: var(--reactor-glow)"/>
                <stop offset="1" style="stop-color: var(--reactor-deep)"/>
            </linearGradient>
            <radialGradient id="{{ $rid }}-center" r="0.5">
                <stop offset="0" stop-color="#ffffff"/>
                <stop offset="0.6" style="stop-color: var(--reactor-bright)"/>
                <stop offset="1" style="stop-color: var(--reactor-glow)"/>
            </radialGradient>
            {{-- 金属に映るコアの光（内側ほど強い） --}}
            <radialGradient id="{{ $rid }}-reflect" r="0.5">
                <stop offset="0.5" style="stop-color: var(--reactor-glow); stop-opacity: 0.45"/>
                <stop offset="1" style="stop-color: var(--reactor-glow); stop-opacity: 0"/>
            </radialGradient>
            <linearGradient id="{{ $rid }}-glass" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#ffffff" stop-opacity="0.16"/>
                <stop offset="1" stop-color="#ffffff" stop-opacity="0"/>
            </linearGradient>

            {{-- 光のにじみ --}}
            <filter id="{{ $rid }}-blur" x="-50%" y="-50%" width="200%" height="200%">
                <feGaussianBlur stdDeviation="3" result="blur"/>
                <feMerge><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge>
            </filter>
            <filter id="{{ $rid }}-blur-strong" x="-50%" y="-50%" width="200%" height="200%">
                <feGaussianBlur stdDeviation="8" result="blur"/>
                <feMerge><feMergeNode in="blur"/><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge>
            </filter>
            {{-- 電気の光（細い線を、蛍光灯のように強くにじませる） --}}
            <filter id="{{ $rid }}-neon" x="-50%" y="-50%" width="200%" height="200%">
                <feGaussianBlur stdDeviation="1.4" result="near"/>
                <feGaussianBlur stdDeviation="3.5" result="far"/>
                <feMerge><feMergeNode in="far"/><feMergeNode in="near"/><feMergeNode in="near"/><feMergeNode in="SourceGraphic"/></feMerge>
            </filter>
            {{-- 金属の鋭い映り込み（少しだけにじませる） --}}
            <filter id="{{ $rid }}-glint" x="-20%" y="-20%" width="140%" height="140%">
                <feGaussianBlur stdDeviation="0.8"/>
            </filter>

            <filter id="{{ $rid }}-drop" x="-30%" y="-30%" width="160%" height="160%">
                <feGaussianBlur in="SourceAlpha" stdDeviation="2.2"/><feOffset dx="1.6" dy="2.6" result="o"/>
                <feFlood flood-color="#000" flood-opacity="0.85"/><feComposite in2="o" operator="in" result="sh"/>
                <feMerge><feMergeNode in="sh"/><feMergeNode in="SourceGraphic"/></feMerge>
            </filter>
            <clipPath id="{{ $rid }}-lens"><circle cx="200" cy="200" r="147"/></clipPath>
            {{-- コアの土台の内側（形 2 の背面のコイルを、コアを囲む金属の内側に収める） --}}
            <clipPath id="{{ $rid }}-core"><circle cx="200" cy="200" r="84"/></clipPath>

            {{-- ===== コイルの部品（真上の1つを描き、回して8個並べる） ===== --}}
            {{-- 土台の板・一段高い縁・くぼみ・光る窓 --}}
            <path id="{{ $rid }}-coil-frame" d="{{ $sector(104, 147, -19.4, 19.4) }}"/>
            <path id="{{ $rid }}-coil-rim" d="{{ $sector(106.5, 144.5, -17.5, 17.5) }}"/>
            <path id="{{ $rid }}-coil-recess" d="{{ $sector(109, 142, -15.6, 15.6) }}"/>
            <path id="{{ $rid }}-coil-window" d="{{ $sector(112, 139, -13.8, 13.8) }}"/>
            {{-- 窓の中の電気の線（円弧5本） --}}
            <path id="{{ $rid }}-coil-lines" d="{{ $arc(115.5, -12.5, 12.5) }} {{ $arc(120.5, -12.5, 12.5) }} {{ $arc(125.5, -12.5, 12.5) }} {{ $arc(130.5, -12.5, 12.5) }} {{ $arc(135.5, -12.5, 12.5) }}"/>
            {{-- 窓の上下を押さえる金属の棒・左右の留め金・ねじ --}}
            <path id="{{ $rid }}-coil-rails" d="{{ $sector(138.4, 140.6, -15.6, 15.6) }} {{ $sector(110.4, 112.6, -15.6, 15.6) }}"/>
            <path id="{{ $rid }}-coil-clamps" d="{{ $sector(117, 134, -16.8, -14) }} {{ $sector(117, 134, 14, 16.8) }}"/>
            <g id="{{ $rid }}-coil-screws">
                {!! $dot(145.6, -18, 1.3) !!}
                {!! $dot(145.6, 18, 1.3) !!}
                {!! $dot(105.6, -17, 1.1) !!}
                {!! $dot(105.6, 17, 1.1) !!}
            </g>
            {{-- 窓のガラスの映り込み --}}
            <path id="{{ $rid }}-coil-shine" d="{{ $arc(137.6, -11.9, 3.8) }}"/>
            {{-- コイルの間の金属の支え（18°を中心に ±2.7°）と、その中央の溝 --}}
            <path id="{{ $rid }}-spoke" d="{{ $sector(103, 148, 19.1, 25.9) }}"/>
            <path id="{{ $rid }}-spoke-groove" d="M{{ $pt(106, 22.5) }} L{{ $pt(145, 22.5) }}"/>

            {{-- ===== 外枠の部品 ===== --}}
            {{-- 外の帯の継ぎ目（18°）・内の帯のボルト（0°） --}}
            <path id="{{ $rid }}-seam" d="M{{ $pt(176.5, 0) }} L{{ $pt(181.5, 0) }}"/>
            <path id="{{ $rid }}-seam-light" d="M{{ $pt(176.5, 0.7) }} L{{ $pt(181.5, 0.7) }}"/>
            <circle id="{{ $rid }}-bolt" cx="200" cy="{{ 200 - 160.5 }}" r="2.4"/>
            {{-- コイルの窓のガラスの筒（D-206-02）：窓の形で切る・筒の映り込み（外と内の縁が明るく、真ん中は透ける）・光のにじみ --}}
            <clipPath id="{{ $rid }}-glass-window"><use href="#{{ $rid }}-coil-window"/></clipPath>
            <linearGradient id="{{ $rid }}-glass-tube" gradientUnits="userSpaceOnUse" x1="200" y1="61" x2="200" y2="88">
                <stop offset="0" stop-color="#ffffff" stop-opacity="0.5"/><stop offset="0.1" stop-color="#ffffff" stop-opacity="0.12"/>
                <stop offset="0.32" stop-color="#ffffff" stop-opacity="0"/><stop offset="0.62" stop-color="#000000" stop-opacity="0.16"/>
                <stop offset="0.88" stop-color="#ffffff" stop-opacity="0.06"/><stop offset="1" stop-color="#ffffff" stop-opacity="0.32"/>
            </linearGradient>
            <filter id="{{ $rid }}-glass-soft" x="-20%" y="-50%" width="140%" height="200%"><feGaussianBlur stdDeviation="2.6"/></filter>
        </defs>
    </svg>

    {{-- 周りに広がる光（脈打つ） --}}
    <svg class="reactor-layer reactor-halo" viewBox="0 0 400 400" aria-hidden="true">
        <circle cx="200" cy="200" r="199" fill="url(#{{ $rid }}-halo)"/>
    </svg>

    {{-- HUD の円（ゆっくり回る。金属ではない） --}}
    <svg class="reactor-layer reactor-hud reactor-hud-a" viewBox="0 0 400 400" aria-hidden="true">
        <circle cx="200" cy="200" r="173" fill="none" stroke-width="1.5" stroke-dasharray="70 18 140 24 40 30 160 40"/>
    </svg>
    <svg class="reactor-layer reactor-hud reactor-hud-b" viewBox="0 0 400 400" aria-hidden="true">
        <circle cx="200" cy="200" r="168.5" fill="none" stroke-width="3" stroke-dasharray="1 5" opacity="0.6"/>
        <circle cx="200" cy="200" r="185" fill="none" stroke-width="1" stroke-dasharray="4 10" opacity="0.6"/>
    </svg>
    {{-- 外側に広がる電子の輪（4本。左回り・右回りを交互にし、外ほど薄く・遅くする。リアクターの枠の外にはみ出して描く） --}}
    <svg class="reactor-layer reactor-hud reactor-hud-ring reactor-hud-c" viewBox="0 0 400 400" aria-hidden="true">
        <circle cx="200" cy="200" r="188.5" fill="none" stroke-width="1" stroke-dasharray="120 14 36 14 60 30" opacity="0.7"/>
        <circle cx="200" cy="200" r="192" fill="none" stroke-width="2.6" stroke-dasharray="1 7" opacity="0.5"/>
    </svg>
    <svg class="reactor-layer reactor-hud reactor-hud-ring reactor-hud-d" viewBox="0 0 400 400" aria-hidden="true">
        <circle cx="200" cy="200" r="219" fill="none" stroke-width="2" stroke-dasharray="40 26 8 26 180 50" opacity="0.5"/>
    </svg>
    <svg class="reactor-layer reactor-hud reactor-hud-ring reactor-hud-e" viewBox="0 0 400 400" aria-hidden="true">
        <circle cx="200" cy="200" r="229" fill="none" stroke-width="1" stroke-dasharray="6 6" opacity="0.4"/>
        <circle cx="200" cy="200" r="233" fill="none" stroke-width="1.2" stroke-dasharray="220 40 90 60" opacity="0.45"/>
    </svg>
    <svg class="reactor-layer reactor-hud reactor-hud-ring reactor-hud-f" viewBox="0 0 400 400" aria-hidden="true">
        <circle cx="200" cy="200" r="243" fill="none" stroke-width="0.8" stroke-dasharray="300 24 60 24 140 80" opacity="0.3"/>
        <circle cx="200" cy="200" r="243" fill="none" stroke-width="5" stroke-dasharray="2 46" opacity="0.4"/>
    </svg>

    {{-- ===== 段になった鋼の外枠（半径 147〜182。動かない） ===== --}}
    <svg class="reactor-layer" viewBox="0 0 400 400" aria-hidden="true">
        {{-- 暗い土台は2層目まで（2層目と3層目の間・3層目の2本の金属の輪の間は、後ろの光る線が見えるように空ける） --}}
        <circle cx="200" cy="200" r="165.6" fill="#030405"/>
        {{-- 外の縁 --}}
        <circle cx="200" cy="200" r="197" fill="none" stroke="url(#{{ $rid }}-chrome-a)" stroke-width="6"/>
        {{-- 外の帯 --}}
        <circle cx="200" cy="200" r="179" fill="none" stroke="url(#{{ $rid }}-chrome-b)" stroke-width="6"/>
        {{-- 内の帯 --}}
        <circle cx="200" cy="200" r="160.5" fill="none" stroke="url(#{{ $rid }}-chrome-e)" stroke-width="9"/>
        {{-- 内の縁 --}}
        <circle cx="200" cy="200" r="151" fill="none" stroke="url(#{{ $rid }}-chrome-c)" stroke-width="8"/>
    </svg>
    {{-- 内の縁に映るコアの光（脈打つ） --}}
    <svg class="reactor-layer reactor-reflect" viewBox="0 0 400 400" aria-hidden="true">
        <circle cx="200" cy="200" r="151" fill="none" stroke="url(#{{ $rid }}-reflect)" stroke-width="8"/>
    </svg>
    {{-- 段の間の溝・継ぎ目・ボルト・映り込みと、コイルの土台（動かない） --}}
    <svg class="reactor-layer" viewBox="0 0 400 400" aria-hidden="true">
        {{-- 段の間の溝 --}}
        <circle cx="200" cy="200" r="182.2" fill="none" stroke="#020304" stroke-width="1"/>
        <circle cx="200" cy="200" r="175.8" fill="none" stroke="#020304" stroke-width="1"/>
        <circle cx="200" cy="200" r="200.2" fill="none" stroke="#020304" stroke-width="1"/>
        <circle cx="200" cy="200" r="193.8" fill="none" stroke="#020304" stroke-width="1"/>
        <circle cx="200" cy="200" r="165.6" fill="none" stroke="#020304" stroke-width="1.6"/>
        <circle cx="200" cy="200" r="155.4" fill="none" stroke="#020304" stroke-width="1.8"/>
        {{-- 外の帯の継ぎ目と、内の帯のボルト --}}
        <g>
            @foreach (range(0, 7) as $i)
                <use href="#{{ $rid }}-seam" stroke="#020304" stroke-width="1.6" transform="rotate({{ 22.5 + $i * 45 }} 200 200)"/>
                <use href="#{{ $rid }}-seam-light" stroke="#c7d1d8" stroke-opacity="0.35" stroke-width="0.6" transform="rotate({{ 22.5 + $i * 45 }} 200 200)"/>
                <use href="#{{ $rid }}-bolt" fill="url(#{{ $rid }}-chrome-a)" stroke="#020304" stroke-width="0.8" transform="rotate({{ 22.5 + $i * 45 }} 200 200)"/>
            @endforeach
        </g>
        {{-- 鋭い映り込み（左上と右下） --}}
        <g fill="none" stroke="#ffffff" stroke-linecap="round" filter="url(#{{ $rid }}-glint)">
            <path d="{{ $arc(199.4, 290, 340) }}" stroke-width="1.2" stroke-opacity="0.9"/>
            <path d="{{ $arc(181, 300, 322) }}" stroke-width="1" stroke-opacity="0.7"/>
            <path d="{{ $arc(164.6, 115, 150) }}" stroke-width="1" stroke-opacity="0.5"/>
            <path d="{{ $arc(156.4, 20, 42) }}" stroke-width="0.8" stroke-opacity="0.45"/>
            <path d="{{ $arc(147.8, 205, 235) }}" stroke-width="0.8" stroke-opacity="0.6"/>
        </g>

        {{-- ===== 8個のコイル（半径 103〜148）の土台 ===== --}}
        @include('themes.ironman.components.reactor-coils', ['coilPart' => 'under'])
    </svg>

    {{-- コイルの窓の奥の光（コイルごとにずらして脈打つ。描き直しが残る） --}}
    <svg class="reactor-layer" viewBox="0 0 400 400" aria-hidden="true">
        @include('themes.ironman.components.reactor-coils', ['coilPart' => 'lights'])
    </svg>
    {{-- コイルの電気（うっすら光る線・短い光・長い光。まとまりごとに脈打つ。流れる光は描き直しが残る） --}}
    <svg class="reactor-layer reactor-coil-base" viewBox="0 0 400 400" aria-hidden="true">
        @include('themes.ironman.components.reactor-coils', ['coilPart' => 'base'])
    </svg>
    <svg class="reactor-layer reactor-coil-spark-a" viewBox="0 0 400 400" aria-hidden="true">
        @include('themes.ironman.components.reactor-coils', ['coilPart' => 'spark-a'])
    </svg>
    <svg class="reactor-layer reactor-coil-spark-b" viewBox="0 0 400 400" aria-hidden="true">
        @include('themes.ironman.components.reactor-coils', ['coilPart' => 'spark-b'])
    </svg>
    {{-- コイルの窓のガラスの筒の中を流れる光（ぼかした光の帯と光の粒）と、筒の映り込み（D-206-02） --}}
    <svg class="reactor-layer" viewBox="0 0 400 400" aria-hidden="true">
        @include('themes.ironman.components.reactor-coils', ['coilPart' => 'glass'])
    </svg>

    {{-- コイルの窓のガラス・棒・留め金・ねじ・支えと、コアを囲む金属（半径 84〜104。動かない） --}}
    <svg class="reactor-layer" viewBox="0 0 400 400" aria-hidden="true">
        @include('themes.ironman.components.reactor-coils', ['coilPart' => 'over'])
        <circle cx="200" cy="200" r="101.5" fill="none" stroke="url(#{{ $rid }}-chrome-d)" stroke-width="5"/>
        <circle cx="200" cy="200" r="98.4" fill="none" stroke="#020304" stroke-width="1.6"/>
        <circle cx="200" cy="200" r="91" fill="none" stroke="url(#{{ $rid }}-chrome-e)" stroke-width="13"/>
    </svg>
    {{-- 8つの固定フレーム（真上の形を描き、真上から45°ごとに回して置く。時計の目盛りのように）
         3層目の外の金属の輪（197）→ 3層目の中の光る線の間を通る柱 → 3層目の内の金属の輪（179）→ 2層目との間の光る線 → 2層目の2本の金属の輪（151・160.5）→ コイルの輪 → コアを囲む金属の外 --}}
    <svg class="reactor-layer" viewBox="0 0 400 400" aria-hidden="true">
        <g filter="url(#{{ $rid }}-drop)">
            @foreach (range(0, 7) as $i)
                <g transform="rotate({{ $i * 45 }} 200 200)">
                    {{-- 柱（外ほど太い） --}}
                    <path d="M190,4 L210,4 L211,24 L208.5,100 L191.5,100 L189,24 Z" fill="url(#{{ $rid }}-chrome-b)" stroke="#020304" stroke-width="1.1"/>
                    {{-- 3層目の外の輪を押さえる頭 --}}
                    <path d="M183.5,1 Q183.5,-2 186.5,-2 L213.5,-2 Q216.5,-2 216.5,1 L216.5,6 L211,9 L189,9 L183.5,6 Z" fill="url(#{{ $rid }}-chrome-a)" stroke="#020304" stroke-width="1.1"/>
                    {{-- 3層目の内の輪を押さえる留め金 --}}
                    <rect x="187.5" y="16.5" width="25" height="9" rx="1.5" fill="url(#{{ $rid }}-chrome-d)" stroke="#020304" stroke-width="1"/>
                    {{-- 2層目の2本の輪を押さえる板 --}}
                    <rect x="184.5" y="34.5" width="31" height="21" rx="2.5" fill="url(#{{ $rid }}-chrome-e)" stroke="#020304" stroke-width="1.1"/>
                    <rect x="188.5" y="37.5" width="23" height="15" rx="1.5" fill="url(#{{ $rid }}-chrome-part)" stroke="#020304" stroke-width="0.7"/>
                    {{-- コイルの輪の上の溝（中に光の線） --}}
                    <rect x="195.6" y="58" width="8.8" height="35" rx="1.5" fill="#04070a" stroke="#000" stroke-width="0.7"/>
                    {{-- コアを囲む金属を押さえる足 --}}
                    <path d="M186,95 L214,95 L215,104 L185,104 Z" fill="url(#{{ $rid }}-chrome-a)" stroke="#020304" stroke-width="1.1"/>
                </g>
            @endforeach
        </g>
        @foreach (range(0, 7) as $i)
            <g transform="rotate({{ $i * 45 }} 200 200)">
                {{-- 縁の光（左上から光が当たる面）と、溝・ねじ・光の線 --}}
                <path d="M186,-0.8 h28" stroke="#ffffff" stroke-opacity="0.75" stroke-width="0.7"/>
                <path d="M190.6,9.5 L190,24 L192.3,99" fill="none" stroke="#ffffff" stroke-opacity="0.45" stroke-width="0.7"/>
                <path d="M188.5,17.4 h23" stroke="#ffffff" stroke-opacity="0.45" stroke-width="0.5"/>
                <path d="M185.6,35.6 h29" stroke="#ffffff" stroke-opacity="0.5" stroke-width="0.6"/>
                <path d="M200,61 v29" style="stroke: var(--reactor-glow)" stroke-width="1.4" stroke-opacity="0.9" filter="url(#{{ $rid }}-neon)"/>
                <path d="M200,10 v5.5" style="stroke: var(--reactor-glow)" stroke-width="1" stroke-opacity="0.8" filter="url(#{{ $rid }}-neon)"/>
                <g fill="url(#{{ $rid }}-chrome-a)" stroke="#020304" stroke-width="0.6">
                    <circle cx="188.5" cy="2.5" r="1.9"/><circle cx="211.5" cy="2.5" r="1.9"/>
                    <circle cx="190.5" cy="21" r="1.6"/><circle cx="209.5" cy="21" r="1.6"/>
                    <circle cx="191.5" cy="41" r="1.8"/><circle cx="208.5" cy="41" r="1.8"/><circle cx="191.5" cy="49.5" r="1.8"/><circle cx="208.5" cy="49.5" r="1.8"/>
                    <circle cx="190.5" cy="99.5" r="1.8"/><circle cx="209.5" cy="99.5" r="1.8"/>
                </g>
                <g stroke="#020304" stroke-width="1"><path d="M195.5,41.5 h9 M195.5,45 h9 M195.5,48.5 h9"/></g>
                <g stroke="#020304" stroke-width="0.6"><path d="M187,2.5 h3 M210,2.5 h3 M190,41 h3 M207,41 h3 M190,49.5 h3 M207,49.5 h3"/></g>
                <rect class="reactor-frame-led" x="197" y="0" width="6" height="4.5" rx="1" style="fill: var(--reactor-glow)"/>
            </g>
        @endforeach
    </svg>
    {{-- コアを囲む金属に映るコアの光（脈打つ） --}}
    <svg class="reactor-layer reactor-reflect" viewBox="0 0 400 400" aria-hidden="true">
        <circle cx="200" cy="200" r="91" fill="none" stroke="url(#{{ $rid }}-reflect)" stroke-width="13"/>
    </svg>
    {{-- コアを囲む金属の溝・映り込みと、コアの土台（動かない） --}}
    <svg class="reactor-layer" viewBox="0 0 400 400" aria-hidden="true">
        <circle cx="200" cy="200" r="84.3" fill="none" stroke="#020304" stroke-width="1.4"/>
        <g fill="none" stroke="#ffffff" stroke-linecap="round" filter="url(#{{ $rid }}-glint)">
            <path d="{{ $arc(103.5, 295, 335) }}" stroke-width="0.9" stroke-opacity="0.8"/>
            <path d="{{ $arc(96.8, 120, 160) }}" stroke-width="0.9" stroke-opacity="0.55"/>
        </g>
        <circle cx="200" cy="200" r="83.6" fill="url(#{{ $rid }}-well)"/>
    </svg>

    @if ($variant === 2)
        {{-- 形 2：コアの背面に、外側と同じコイルを小さくして置く。金属は動かさず、中の電気を外側と逆向きに流す（半径 58〜83。描き直しが残る） --}}
        <svg class="reactor-layer" viewBox="0 0 400 400" aria-hidden="true">
            <g clip-path="url(#{{ $rid }}-core)" opacity="0.6">
                <g transform="translate(200 200) scale(0.56) translate(-200 -200)">
                    <g class="reactor-core-coils">
                        @include('themes.ironman.components.reactor-coils', ['coilPart' => 'all'])
                    </g>
                </g>
            </g>
        </svg>
    @endif
    {{-- コアの光（脈打つ） --}}
    <svg class="reactor-layer reactor-core-glow" viewBox="0 0 400 400" aria-hidden="true">
        <circle cx="200" cy="200" r="83" fill="url(#{{ $rid }}-core-glow)"/>
    </svg>

    {{-- ===== 金属で縁取った三角のコア（Mark VI） ===== --}}
    {{-- 三角の後ろに広がる光（脈打つ）。
         1枚のときは、この線そのものに脈打ちを付けていたため、脈打ちの透明度と明るさ（CSS の filter）が、opacity="0.5" と filter（にじみ）の指定より
         優先されていた（指定は効いていなかった）。見た目を変えないよう、ここでも付けない --}}
    <svg class="reactor-layer reactor-tri" viewBox="0 0 400 400" aria-hidden="true">
        <path d="{{ $triangle(82) }}" fill="none" stroke-width="30" stroke-linejoin="round" style="stroke: var(--reactor-glow)"/>
    </svg>
    {{-- 三角の金属（動かない） --}}
    <svg class="reactor-layer" viewBox="0 0 400 400" aria-hidden="true">
        {{-- 金属の縁（外 104・内 58）。角の面取りした面を、コアを囲む金属の輪に、留め具でつなぐ --}}
        <path d="{{ $triangle(104) }} {{ $triangle(58) }}" fill="url(#{{ $rid }}-chrome-c)" fill-rule="evenodd" stroke="#020304" stroke-width="1" stroke-linejoin="round"/>
        <path d="{{ $triangle(97) }}" fill="none" stroke="#020304" stroke-width="1" stroke-linejoin="round"/>
        <g fill="url(#{{ $rid }}-chrome-a)" stroke="#020304" stroke-width="0.8">
            @foreach ([180, 300, 60] as $deg)
                {!! $dot(91, $deg, 4.6) !!}
            @endforeach
        </g>
    </svg>
    {{-- 光る帯（外 76・内 50）と、帯の中を通る明るい線（暗くしすぎない脈打ち） --}}
    <svg class="reactor-layer reactor-tri" viewBox="0 0 400 400" aria-hidden="true">
        <path d="{{ $triangle(94) }} {{ $triangle(70) }}" fill="url(#{{ $rid }}-tri)" fill-rule="evenodd" stroke-linejoin="round" filter="url(#{{ $rid }}-blur-strong)"/>
        <path d="{{ $triangle(82) }}" fill="none" stroke-width="6" stroke-linejoin="round" style="stroke: var(--reactor-bright)" filter="url(#{{ $rid }}-neon)"/>
        <path d="{{ $triangle(82) }}" fill="none" stroke="#ffffff" stroke-width="1.8" stroke-linejoin="round"/>
    </svg>

    {{-- ▽の各辺の光る帯をまたぐ機械（2つずつ・等間隔）。外の金属（外 104〜94）と内の金属（70〜58）をつなぐ。
         上の辺（辺までの距離は、三角の大きさの半分：光る帯は 47〜35）に描き、120°・240°回して置く。
         光る帯の中心線（大きさ 82。辺の長さの半分 71）を3等分する位置（中央から ±23.7） --}}
    <svg class="reactor-layer" viewBox="0 0 400 400" aria-hidden="true">
        {{-- ▽の三層（外の金属・光る帯・内の金属）が分かるよう、外と内の金属を、光る帯のにじみの上に重ねる --}}
        <path d="{{ $triangle(104) }} {{ $triangle(95) }}" fill="url(#{{ $rid }}-chrome-c)" fill-rule="evenodd" stroke="#020304" stroke-width="1" stroke-linejoin="round"/>
        <path d="{{ $triangle(69) }} {{ $triangle(58) }}" fill="url(#{{ $rid }}-chrome-b)" fill-rule="evenodd" stroke="#020304" stroke-width="1" stroke-linejoin="round"/>
        <path d="{{ $triangle(101.5) }}" fill="none" stroke="#ffffff" stroke-opacity="0.25" stroke-width="0.6" stroke-linejoin="round"/>
        <path d="{{ $triangle(66.5) }}" fill="none" stroke="#ffffff" stroke-opacity="0.25" stroke-width="0.6" stroke-linejoin="round"/>
        <g fill="url(#{{ $rid }}-chrome-a)" stroke="#020304" stroke-width="0.8">
            @foreach ([180, 300, 60] as $deg)
                {!! $dot(91, $deg, 4.6) !!}
            @endforeach
        </g>
        <g filter="url(#{{ $rid }}-drop)">
            @foreach ([0, 120, 240] as $deg)
                <g transform="rotate({{ $deg }} 200 200)">
                    @foreach ([-23.7, 23.7] as $x)
                        {{-- 外の金属に掛かる爪・帯をまたぐ橋・内の金属に掛かる爪 --}}
                        <rect x="{{ 200 + $x - 2 }}" y="{{ 200 - 52 }}" width="4" height="6.5" rx="0.6" fill="url(#{{ $rid }}-chrome-a)" stroke="#020304" stroke-width="0.8"/>
                        <rect x="{{ 200 + $x - 1.4 }}" y="{{ 200 - 47 }}" width="2.8" height="13" rx="1" fill="url(#{{ $rid }}-chrome-part)" stroke="#020304" stroke-width="0.8"/>
                        <rect x="{{ 200 + $x - 2 }}" y="{{ 200 - 35 }}" width="4" height="6" rx="0.6" fill="url(#{{ $rid }}-chrome-a)" stroke="#020304" stroke-width="0.8"/>
                    @endforeach
                </g>
            @endforeach
        </g>
        @foreach ([0, 120, 240] as $deg)
            <g transform="rotate({{ $deg }} 200 200)">
                @foreach ([-23.7, 23.7] as $x)
                    <path d="M{{ 200 + $x - 1.7 }},{{ 200 - 51.4 }} h3.4 M{{ 200 + $x - 1.2 }},{{ 200 - 46.4 }} v11.8" stroke="#ffffff" stroke-opacity="0.5" stroke-width="0.5" fill="none"/>
                    <path d="M{{ 200 + $x - 0.6 }},{{ 200 - 44 }} h1.2 M{{ 200 + $x - 0.6 }},{{ 200 - 41 }} h1.2 M{{ 200 + $x - 0.6 }},{{ 200 - 38 }} h1.2" stroke="#020304" stroke-width="0.8"/>
                    <g fill="url(#{{ $rid }}-chrome-a)" stroke="#020304" stroke-width="0.5">
                        <circle cx="{{ 200 + $x }}" cy="{{ 200 - 48.8 }}" r="0.7"/>
                        <circle cx="{{ 200 + $x }}" cy="{{ 200 - 32 }}" r="0.7"/>
                    </g>
                @endforeach
            </g>
        @endforeach
    </svg>

    {{-- ===== 金属の輪で囲んだ中心の光 ===== --}}
    <svg class="reactor-layer" viewBox="0 0 400 400" aria-hidden="true">
        <circle cx="200" cy="200" r="25.25" fill="none" stroke="url(#{{ $rid }}-chrome-a)" stroke-width="3.5"/>
        <circle cx="200" cy="200" r="23.4" fill="none" stroke="#020304" stroke-width="1"/>
    </svg>
    {{-- 中心の光（脈打つ）。1枚のときは、脈打ちの明るさ（CSS の filter）が filter（にじみ）の指定より優先されていた（指定は効いていなかった）ため、ここでも付けない --}}
    <svg class="reactor-layer reactor-center" viewBox="0 0 400 400" aria-hidden="true">
        <circle cx="200" cy="200" r="22.5" fill="url(#{{ $rid }}-center)"/>
    </svg>

    {{-- 前面のガラスの映り込み（動かない） --}}
    <svg class="reactor-layer" viewBox="0 0 400 400" aria-hidden="true">
        <g clip-path="url(#{{ $rid }}-lens)">
            <ellipse cx="150" cy="118" rx="130" ry="56" transform="rotate(-32 150 118)" fill="url(#{{ $rid }}-glass)"/>
        </g>
    </svg>
</div>
