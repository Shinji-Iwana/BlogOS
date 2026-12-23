{{--
    AI の稼働状況のパネル（ironman のトップページ。D-164-03）

    受け取る値：$aiCrew（App\Services\Dashboard\AiCrewService::status）、$withBar（任意。false なら見出しの帯（AI CREW 稼働状況・同時に動く数）を出さない。トップページは出さない。D-206）
    ・役ごとに、画像・状態・実行中と待ちの数を出す。状態は running（動いている）／waiting（順番待ち）／rest（休憩中）
    ・動いているパネルは、マウスを乗せたときと同じ見た目（背景の光・枠を流れる電気）にし、アークリアクターから線を引く
    ・休憩中・順番待ちのパネルは暗くし、動かさない。休憩中は休憩の画像にする
    ・開いている間は、アークリアクターと同じく 10秒ごとに読み直して切り替える。会話は、音声の操作中かで切り替える（js/dashboard/crew.js）
--}}
@php
    $withBar ??= true;
    $theme = app(\App\Services\ThemeService::class);
    $crewImages = collect(array_keys(\App\Services\Dashboard\AiCrewService::MEMBERS))->push('rest')
        ->mapWithKeys(fn ($key) => [$key => $theme->assetUrl("images/crew/{$key}.png")]);
    $crewState = function (array $count): string {
        return $count['running'] > 0 ? 'running' : ($count['waiting'] > 0 ? 'waiting' : 'rest');
    };
@endphp
<section class="hud-crew" aria-label="AI の稼働状況" data-crew-images='@json($crewImages)'>
    @if ($withBar)
        <div class="hud-crew-bar">
            <span class="hud-crew-title">AI CREW</span>
            <span class="hud-crew-title-ja">稼働状況</span>
            <span class="hud-crew-lanes">同時に動く数：AI <strong data-crew-ai>{{ $aiCrew['ai'] }}</strong>/{{ $aiCrew['lanes'] }} ・ 会話 <strong data-crew-talk>0</strong>/1</span>
        </div>
    @endif
    <div class="hud-crew-grid">
        @foreach (\App\Services\Dashboard\AiCrewService::MEMBERS as $key => $member)
            @php
                $count = $aiCrew['members'][$key];
                $state = $crewState($count);
            @endphp
            <section class="hud-panel hud-crew-panel" data-crew="{{ $key }}" data-crew-state="{{ $state }}" data-doing="{{ $member['doing'] }}">
                <header class="hud-panel-head">
                    <span class="hud-panel-code">{{ $member['code'] }}</span>
                    <span class="hud-panel-label">{{ $member['label'] }}</span>
                </header>
                <div class="hud-crew-figure"><img alt="" src="{{ $crewImages[$state === 'rest' ? 'rest' : $key] }}"></div>
                <p class="hud-crew-state">{{ $state === 'running' ? $member['doing'] : ($state === 'waiting' ? '順番待ち' : '休憩中') }}</p>
                <p class="hud-crew-count">
                    @if ($key === 'talk')
                        &nbsp;
                    @else
                        実行中 <strong>{{ $count['running'] }}</strong> ／ 待ち <strong>{{ $count['waiting'] }}</strong>
                    @endif
                </p>
            </section>
        @endforeach
    </div>
</section>
