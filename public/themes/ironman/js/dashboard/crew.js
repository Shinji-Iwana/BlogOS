/**
 * ==========================================================
 * dashboard/crew.js
 * ----------------------------------------------------------
 * ironman のトップページの、AI の稼働状況のパネル（D-164-03・D-206-01・D-207-01）。
 *
 * ・役ごとのパネル（themes/ironman/components/ai-crew）を、状態（running：動いている／waiting：順番待ち／rest：休憩中）で切り替える
 * ・状態は、アークリアクターと同じ 10秒ごとの読み直し（api.reactor.status の crew。js/script.js が blogos:reactor-status で知らせる）
 * ・会話（音声の操作）は、ブラウザで分かる（body の voice-listening・voice-thinking・voice-speaking）ので、ここで切り替える
 * ・線は、全ての役に薄く（流さずに）引き、動いている役の線だけ明るくして電気を流す（色と光は components/dashboard.css）。狭い画面では線を出さない
 *   ・役のパネルがアークリアクターの周りに並ぶとき（1025px 以上。components/dashboard-panels.css）：アークリアクターの縁から、パネルへまっすぐ
 *   ・下に横に並ぶとき（今は使わない。周りに並ばない形に戻したとき用）：アークリアクターの下から出て、左右の列の下で横に折れ、パネルの上の縁へ下りる
 *     （線どうしが交わらないよう、遠い役ほど外寄りから出て、高い所で折れる）
 * ・周りに並ぶときは、上下の3つずつ（横長。1280px 以上）のパネルと、iPad の幅（1025〜1279px。上下に4つずつの縦長）の8つのパネルの、アークリアクターの外の輪にかかる部分を、輪を囲む16角形に沿ってまっすぐ削る
 *   （パネルの形 clip-path・枠の線 ::after の --crew-ring・枠を流れる電気 .hud-panel-flow の path を、削った形にする）
 * ・同期の役（定期実行のパネルに出す裏の処理を数える。D-211-01）は、定期実行のパネルと線でつなぐ
 *   （置く位置は components/dashboard-panels.css。PC は左下、iPad は下の左端。D-211-02）（同期が動いている間は、線を流し、定期実行のパネルも乗せたときと同じにする。D-211-02）
 * ・見た目は css/components/crew.css・dashboard-panels.css
 *
 * 読み込み：themes/ironman/dashboard/index（ThemeService::assetUrl で更新日時を付ける）
 * ==========================================================
 */

(function () {
    'use strict';

    const SVG_NS = 'http://www.w3.org/2000/svg';
    const WIDE = window.matchMedia('(min-width: 1025px)');
    // iPad の横向きの幅（1025〜1279px）。役のパネルはアークリアクターの上下に4つずつ並び、8つとも削る（components/dashboard-panels.css。D-207-01）
    const TABLET = window.matchMedia('(min-width: 1025px) and (max-width: 1279px)');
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

        // 周りに並ぶとき：横長のパネル（上下の3つずつ）の、アークリアクターの外の輪にかかる部分を、輪を囲む16角形に沿って
        // まっすぐ削る（台形のように、アークリアクターに沿う形。真上・真下のパネルは縁に台形のくぼみ、斜めのパネルは内側の角が斜めに切れる）。
        // パネルの形（clip-path）・枠の線（::after。--crew-ring）・枠を流れる電気（.hud-panel-flow の path）を、削った形にする
        const WIDE_KEYS = ['talk', 'plan', 'write', 'design', 'sync', 'score'];
        // 削る円の半径：アークリアクターの外の HUD の輪（アークリアクターの幅の半分の 1.21 倍）の少し外
        const cutRadius = (ring) => (ring.width / 2) * 1.21 + 6;
        function shapePanels(ring) {
            const on = WIDE.matches && getComputedStyle(section).position === 'absolute';
            panels.forEach((panel) => {
                const wide = TABLET.matches || WIDE_KEYS.includes(panel.dataset.crew);
                if (!on || !wide) {
                    panel.style.removeProperty('clip-path');
                    panel.style.removeProperty('--crew-ring');
                    panel.classList.remove('is-shaped');

                    return;
                }
                const rect = panel.getBoundingClientRect();
                const w = rect.width;
                const h = rect.height;
                // パネルの中で見た、アークリアクターの中心
                const ccx = ring.left + ring.width / 2 - rect.left;
                const ccy = ring.top + ring.height / 2 - rect.top;
                const radius = cutRadius(ring);
                // 輪を囲む16角形（内に接する円の半径 r。真上・真下・45° ごとに辺が来る）の、中心から向き (ux, uy) に進んだときの縁までの距離
                const SIDES = 16;
                const reachOf = (ux, uy, r) => {
                    let most = 0;
                    for (let k = 0; k < SIDES; k++) {
                        const a = k * 2 * Math.PI / SIDES;
                        most = Math.max(most, ux * Math.cos(a) + uy * Math.sin(a));
                    }

                    return r / most;
                };
                // 四隅を斜めに削った八角形（今のパネルと同じ形）の縁をたどり、16角形の中に入る点を、16角形の縁へ押し出す
                const outline = (inset, r) => {
                    const c = 12;
                    const v = [[c, inset], [w - c, inset], [w - inset, c], [w - inset, h - c], [w - c, h - inset], [c, h - inset], [inset, h - c], [inset, c]];
                    const points = [];
                    v.forEach((a, k) => {
                        const b = v[(k + 1) % v.length];
                        const steps = Math.max(1, Math.ceil(Math.hypot(b[0] - a[0], b[1] - a[1]) / 3));
                        for (let t = 0; t < steps; t++) {
                            let x = a[0] + (b[0] - a[0]) * t / steps;
                            let y = a[1] + (b[1] - a[1]) * t / steps;
                            const dist = Math.hypot(x - ccx, y - ccy);
                            const limit = dist > 0 ? reachOf((x - ccx) / dist, (y - ccy) / dist, r) : r;
                            if (dist < limit) {
                                x = ccx + (x - ccx) * limit / dist;
                                y = ccy + (y - ccy) * limit / dist;
                            }
                            points.push([x, y]);
                        }
                    });

                    return points;
                };
                const css = (list) => list.map(([x, y]) => `${x.toFixed(1)}px ${y.toFixed(1)}px`).join(', ');
                const outer = outline(0, radius);
                const inner = outline(1, radius + 1);
                panel.style.clipPath = `polygon(${css(outer)})`;
                panel.style.setProperty('--crew-ring', `polygon(evenodd, ${css(outer)}, ${css(outer.slice(0, 1))}, ${css(inner)}, ${css(inner.slice(0, 1))})`);
                panel.classList.add('is-shaped');
                const d = inner.map(([x, y], k) => `${k === 0 ? 'M' : 'L'}${x.toFixed(1)} ${y.toFixed(1)}`).join(' ') + ' Z';
                panel.querySelectorAll(':scope > .hud-panel-flow path').forEach((path) => path.setAttribute('d', d));
            });
        }

        // 同期のパネルと定期実行のパネルをつなぐ線（D-211-02。同期のパネルの下の縁から、定期実行のパネルの上の縁へまっすぐ）。
        // 同期が動いている間は、線を流し、定期実行のパネルもマウスを乗せたときと同じにする（is-crew-linked。components/dashboard-panels.css）
        function drawScheduleLink(box) {
            const sync = panels.find((panel) => panel.dataset.crew === 'sync');
            const schedule = board.querySelector('.hud-schedule-panel');
            if (!sync || !schedule) {
                return;
            }
            const busy = sync.dataset.crewState === 'running';
            schedule.classList.toggle('is-crew-linked', busy);
            if (!WIDE.matches) {
                return;
            }
            const a = sync.getBoundingClientRect();
            const b = schedule.getBoundingClientRect();
            const x = a.left + a.width / 2 - box.left;
            const sy = a.bottom - box.top;
            const ey = b.top - box.top;
            if (ey <= sy) {
                return;
            }
            const d = `M${x.toFixed(1)},${sy.toFixed(1)} L${x.toFixed(1)},${ey.toFixed(1)}`;
            const group = element('g', { class: 'hud-connector hud-crew-connector hud-schedule-link' + (busy ? ' is-active is-flowing' : ''), 'data-state': 'ok' });
            group.append(
                element('path', { class: 'hud-connector-line', d }),
                element('path', { class: 'hud-connector-flow', d }),
                element('circle', { class: 'hud-connector-start', cx: x.toFixed(1), cy: sy.toFixed(1), r: 2.5 }),
                element('circle', { class: 'hud-connector-end', cx: x.toFixed(1), cy: ey.toFixed(1), r: 3.5 }),
            );
            svg.append(group);
        }

        function drawLines() {
            svg.replaceChildren();
            drawScheduleLink(board.getBoundingClientRect());
            const reactorForShape = board.querySelector('.hud-reactor .reactor-svg');
            if (reactorForShape) {
                shapePanels(reactorForShape.getBoundingClientRect());
            }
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
            // 下に横に並ぶときの、アークリアクターと左右の列の下の縁（この下で線が横に折れる。役のパネルの上の余白の中）
            const upperBottom = Math.max(...Array.from(core.querySelectorAll(':scope > .hud-panels, :scope > .hud-reactor'))
                .map((item) => item.getBoundingClientRect().bottom - box.top));
            // 役のパネルがアークリアクターの周りに並んでいるとき（components/dashboard-panels.css。1280px 以上）：中心から役のパネルへ、まっすぐ線を引く
            // （アークリアクターの縁 → パネルの、アークリアクター側の縁。間にほかのパネルはない）
            const orbit = getComputedStyle(section).position === 'absolute';
            // 下に横に並ぶとき：線どうしが交わらないよう、左右に分け、遠い役ほど、アークリアクターの外寄りから出て高い所で横に折れる
            // （近い役ほど、真下寄りから出て低い所で折れる）
            const order = new Map();
            if (!orbit) {
                const sides = { left: [], right: [] };
                panels.forEach((panel) => {
                    const r = panel.getBoundingClientRect();
                    const x = r.left + r.width / 2 - box.left;
                    sides[x < cx ? 'left' : 'right'].push({ panel, far: Math.abs(x - cx) });
                });
                Object.entries(sides).forEach(([name, list]) => {
                    list.sort((a, b) => b.far - a.far).forEach((item, k) => order.set(item.panel, { k, n: list.length, left: name === 'left' }));
                });
            }
            panels.forEach((panel) => {
                const busy = panel.dataset.crewState === 'running';
                const rect = panel.getBoundingClientRect();
                let sx;
                let sy;
                let ex;
                let ey;
                let d;
                if (orbit) {
                    const px = rect.left + rect.width / 2 - box.left;
                    const py = rect.top + rect.height / 2 - box.top;
                    const length = Math.hypot(px - cx, py - cy) || 1;
                    const dx = (px - cx) / length;
                    const dy = (py - cy) / length;
                    // 中心から伸ばした線が、パネルの四角に入る点（x・y それぞれの縁に届く距離の、遠い方）
                    const reach = (low, high, from, step) => (Math.abs(step) < 1e-6 ? -Infinity : Math.min((low - from) / step, (high - from) / step));
                    const enter = Math.max(
                        reach(rect.left - box.left, rect.right - box.left, cx, dx),
                        reach(rect.top - box.top, rect.bottom - box.top, cy, dy),
                    );
                    // 削ったパネルは、削った16角形の上（見えている縁）まで
                    const end = panel.classList.contains('is-shaped') ? Math.max(enter, cutRadius(ring) / Math.cos(Math.PI / 16)) : enter;
                    sx = cx + radius * dx;
                    sy = cy + radius * dy;
                    ex = cx + end * dx;
                    ey = cy + end * dy;
                    d = `M${sx.toFixed(1)},${sy.toFixed(1)} L${ex.toFixed(1)},${ey.toFixed(1)}`;
                } else {
                    // 折れる高さは、線ごとに少しずらす（重ならないように）
                    const place = order.get(panel);
                    const turnY = upperBottom + 10 + place.k * 7;
                    const angle = Math.PI / 2 + (place.left ? 1 : -1) * (place.n - place.k) * 0.12;
                    sx = cx + radius * Math.cos(angle);
                    sy = cy + radius * Math.sin(angle);
                    ex = rect.left + rect.width / 2 - box.left;
                    ey = rect.top - box.top;
                    d = `M${sx.toFixed(1)},${sy.toFixed(1)} L${sx.toFixed(1)},${turnY.toFixed(1)} L${ex.toFixed(1)},${turnY.toFixed(1)} L${ex.toFixed(1)},${ey.toFixed(1)}`;
                }
                const group = element('g', { class: 'hud-connector hud-crew-connector' + (busy ? ' is-active is-flowing' : ''), 'data-state': 'ok' });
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
        TABLET.addEventListener('change', drawLines);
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
