{{--
    トップページ（ironman）の数字のパネルの見出し（D-206）。状態のパネル（components/status-panel）と同じ形：上に英字・下に日本語、右に判定
    受け取る値：$code（英字）、$label（日本語）、$state（任意。ok・warn・error・none。省くと判定を出さない）
--}}
@php
    $stateTexts = ['ok' => 'NORMAL', 'warn' => 'CAUTION', 'error' => 'ALERT', 'none' => 'STANDBY'];
@endphp
<header class="hud-panel-head">
    <span class="hud-panel-code">{{ $code }}</span>
    <span class="hud-panel-label">{{ $label }}</span>
    @isset($state)
        <span class="hud-panel-state"><span class="hud-dot"></span>{{ $stateTexts[$state] }}</span>
    @endisset
</header>
