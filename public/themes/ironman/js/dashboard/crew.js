/**
 * ==========================================================
 * dashboard/crew.js
 * ----------------------------------------------------------
 * ironman のトップページの、AI の稼働状況のパネル（D-164-03）。
 *
 * ・役ごとのパネル（themes/ironman/components/ai-crew）を、状態（running：動いている／waiting：順番待ち／rest：休憩中）で切り替える
 * ・状態は、アークリアクターと同じ 10秒ごとの読み直し（api.reactor.status の crew。js/script.js が blogos:reactor-status で知らせる）
 * ・会話（音声の操作）は、ブラウザで分かる（body の voice-listening・voice-thinking・voice-speaking）ので、ここで切り替える
 * ・パソコンの幅では、アークリアクターの外枠の下の縁から、動いているパネルの上の縁へ線を引き、電気を流す
 *   （線は、見出しの行の上で横に折れてから下りる。線ごとに折れる高さを少しずらす）。狭い画面では線を出さない
 * ・見た目は css/components/crew.css
 *
 * 読み込み：themes/ironman/dashboard/index（ThemeService::assetUrl で更新日時を付ける）
 * ==========================================================
 */

(function () {
    'use strict';

    const SVG_NS = 'http://www.w3.org/2000/svg';
    const WIDE = window.matchMedia('(min-width: 1025px)');
    const VOICES = ['voice-listening', 'voice-thinking', 'voice-speaking'];
    // AI の同時に動く数に入れない役
    const NOT_AI = ['sync', 'talk'];

    function element(name, attributes) {
        const node = document.createElementNS(SVG_NS, name);
        Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value));

        return node;
    }

    function start() {
        const board = document.querySelector('.hud-board');
        const section = board && board.querySelector('.hud-crew');
        const svg = board && board.querySelector('.hud-crew-connectors');
        const core = board && board.querySelector('.hud-core');
        if (!section || !svg || !core) {
            return;
        }

        let images = {};
        try {
            images = JSON.parse(section.dataset.crewImages || '{}');
        } catch (e) {
            images = {};
        }
        const panels = Array.from(section.querySelectorAll('.hud-crew-panel'));
        let lastCrew = null;

        function drawLines() {
            svg.replaceChildren();
            if (!WIDE.matches) {
                return;
            }
            const reactor = board.querySelector('.hud-reactor .reactor-svg') || board.querySelector('.hud-reactor');
            if (!reactor) {
                return;
            }
            const box = board.getBoundingClientRect();
            const ring = reactor.getBoundingClientRect();
            const cx = ring.left + ring.width / 2 - box.left;
            const cy = ring.top + ring.height / 2 - box.top;
            const radius = (ring.width / 2) * 0.93;
            const top = section.getBoundingClientRect().top - box.top;
            const coreBottom = core.getBoundingClientRect().bottom - box.top;
            const running = panels.filter((panel) => panel.dataset.crewState === 'running');
            running.forEach((panel, index) => {
                const rect = panel.getBoundingClientRect();
                const ex = rect.left + rect.width / 2 - box.left;
                const ey = rect.top - box.top;
                // 折れる高さは、線ごとに少しずらす（重ならないように）
                const turnY = coreBottom + (top - coreBottom) * (0.2 + 0.6 * (index + 1) / (running.length + 1));
                const angle = Math.max(Math.PI * 0.2, Math.min(Math.PI * 0.8, Math.atan2(turnY - cy, ex - cx)));
                const sx = cx + radius * Math.cos(angle);
                const sy = cy + radius * Math.sin(angle);
                const d = `M${sx.toFixed(1)},${sy.toFixed(1)} L${sx.toFixed(1)},${turnY.toFixed(1)} L${ex.toFixed(1)},${turnY.toFixed(1)} L${ex.toFixed(1)},${ey.toFixed(1)}`;
                const group = element('g', { class: 'hud-connector hud-crew-connector is-active is-flowing', 'data-state': 'ok' });
                group.append(
                    element('path', { class: 'hud-connector-line', d }),
                    element('path', { class: 'hud-connector-flow', d }),
                    element('circle', { class: 'hud-connector-start', cx: sx.toFixed(1), cy: sy.toFixed(1), r: 2.5 }),
                    element('circle', { class: 'hud-connector-end', cx: ex.toFixed(1), cy: ey.toFixed(1), r: 3.5 }),
                );
                svg.append(group);
            });
        }

        // 1つのパネルを切り替える
        function setPanel(panel, state, running, waiting) {
            const key = panel.dataset.crew;
            panel.dataset.crewState = state;
            const image = panel.querySelector('.hud-crew-figure img');
            const src = images[state === 'rest' ? 'rest' : key];
            if (image && src && image.getAttribute('src') !== src) {
                image.setAttribute('src', src);
            }
            panel.querySelector('.hud-crew-state').textContent = state === 'running' ? panel.dataset.doing : (state === 'waiting' ? '順番待ち' : '休憩中');
            if (key !== 'talk') {
                const counts = panel.querySelectorAll('.hud-crew-count strong');
                if (counts.length === 2) {
                    counts[0].textContent = String(running);
                    counts[1].textContent = String(waiting);
                }
            }
        }

        function talking() {
            return VOICES.some((name) => document.body.classList.contains(name));
        }

        // 状態を反映する（crew が null なら、会話だけ切り替える）
        function apply(crew) {
            if (crew && crew.members) {
                lastCrew = crew;
                let ai = 0;
                panels.forEach((panel) => {
                    const key = panel.dataset.crew;
                    if (key === 'talk') {
                        return;
                    }
                    const count = crew.members[key] || { running: 0, waiting: 0 };
                    const state = count.running > 0 ? 'running' : (count.waiting > 0 ? 'waiting' : 'rest');
                    if (!NOT_AI.includes(key)) {
                        ai += count.running;
                    }
                    setPanel(panel, state, count.running, count.waiting);
                });
                const aiCount = section.querySelector('[data-crew-ai]');
                if (aiCount) {
                    aiCount.textContent = String(ai);
                }
            }
            const talk = panels.find((panel) => panel.dataset.crew === 'talk');
            const on = talking();
            if (talk) {
                setPanel(talk, on ? 'running' : 'rest', on ? 1 : 0, 0);
            }
            const talkCount = section.querySelector('[data-crew-talk]');
            if (talkCount) {
                talkCount.textContent = on ? '1' : '0';
            }
            requestAnimationFrame(drawLines);
        }

        document.addEventListener('blogos:reactor-status', (event) => apply(event.detail && event.detail.crew));
        new MutationObserver(() => apply(null)).observe(document.body, { attributes: true, attributeFilter: ['class'] });
        window.addEventListener('resize', drawLines);
        window.addEventListener('load', drawLines);
        WIDE.addEventListener('change', drawLines);
        // 右パネルを閉じて、アークリアクターが真ん中に戻ったとき（js/script.js。D-198）
        document.addEventListener('blogos:reactor-placed', drawLines);
        if ('ResizeObserver' in window) {
            new ResizeObserver(() => drawLines()).observe(board);
        }
        apply(lastCrew);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
