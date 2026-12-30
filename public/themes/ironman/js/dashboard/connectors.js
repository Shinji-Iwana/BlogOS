/**
 * ==========================================================
 * dashboard/connectors.js
 * ----------------------------------------------------------
 * ironman のトップページで、アークリアクターからパネルへ、HUD の線を引く（D-49-09・D-73-03・D-206-01・D-207-01）。
 *
 * ・パソコンの幅（1025px 以上）だけ描く。狭い画面では消す
 * ・線を引くのは、トップページのパネル（.hud-status-panel）。普段は薄く（流さずに）出し、マウスを乗せている
 *   （キーボードで選んでいる・指で触って選んだ）パネルの線だけ明るくして、電気を流す
 *   （流すかは、アニメーションの設定 connectors。止めているときは、線だけ出す。js/script.js の BlogOSAnimations）
 * ・AI の稼働状況の役のパネルがアークリアクターの周りに並ぶとき（1280px 以上。components/dashboard-panels.css）：
 *   ・左右の列のパネル：横の役（同期・検閲）と斜めの役のパネルの間のすき間を通る（輪の外に出てから、輪と列の間を縦に進み、パネルの縁に横から届く）。
 *     同じすき間を通る線は、アークリアクターに近いパネルほど、横の道はすき間の中心寄り・縦の道は外を通す（線どうしが交わらない）
 *   ・真ん中の列のパネル（アークリアクターの下の定期実行）：真下の役と斜めの役のパネルの間のすき間を、縦にまっすぐ通る
 * ・iPad の横向きの幅（1025〜1279px。役のパネルがアークリアクターの上下に4つずつ）：
 *   ・左右の列のパネル：上の4つと下の4つの間（アークリアクターの横）を横に進み、輪と列の間を縦に進んで、パネルの縁に横から届く
 *   ・真ん中の列のパネル（定期実行）：アークリアクターの真下から、まっすぐ下りる
 * ・下に並ぶとき（今は使わない。役のパネルが周りに並ばない形に戻したとき用）：左右の列のパネルは、アークリアクターの縁からパネルの方向へ斜めに出て、横に折れてパネルの縁に届く。
 *   アークリアクターの真下のパネル（定期実行）へは、真下にまっすぐ下りる
 * ・線の色はパネルの状態（data-state）に合わせる（色と光の流れは components/dashboard.css）
 * ・パネルの大きさは中身で変わるため、表示した後に位置を測って描き、大きさが変わったら描き直す
 * ・パネルにマウスを乗せている間は、知らせ（blogos:panel-hover）を出す（アークリアクターを、その間だけ動かす設定のため。js/script.js）
 *
 * 読み込み：themes/ironman/dashboard/index（ThemeService::assetUrl で更新日時を付ける）
 * ==========================================================
 */

(function () {
    'use strict';

    const SVG_NS = 'http://www.w3.org/2000/svg';

    // アークリアクターの SVG（400×400）で、線を出す半径（外枠の外側 182 の少し外）
    const START_RADIUS = 186 / 200;

    // パソコンの幅（components/dashboard.css の、左右に並べる幅と同じ）
    const WIDE = window.matchMedia('(min-width: 1025px)');
    // iPad の横向きの幅（1025〜1279px）。役のパネルはアークリアクターの上下に4つずつ並ぶ（components/dashboard-panels.css。D-207-01）
    const TABLET = window.matchMedia('(min-width: 1025px) and (max-width: 1279px)');

    // 線を引くパネル（並び順が、線の順）
    const PANELS = '.hud-status-panel';

    function element(name, attributes) {
        const node = document.createElementNS(SVG_NS, name);
        Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value));

        return node;
    }

    const point = (x, y) => `${x.toFixed(1)},${y.toFixed(1)}`;

    function draw(board, svg) {
        svg.replaceChildren();
        if (!WIDE.matches) {
            return;
        }

        const reactor = board.querySelector('.hud-reactor .reactor-svg');
        const core = board.querySelector('.hud-core');
        if (!reactor || !core) {
            return;
        }

        const box = board.getBoundingClientRect();
        const ring = reactor.getBoundingClientRect();
        const cx = ring.left + ring.width / 2 - box.left;
        const cy = ring.top + ring.height / 2 - box.top;
        const radius = (ring.width / 2) * START_RADIUS;

        svg.setAttribute('viewBox', `0 0 ${box.width} ${box.height}`);
        // AI の稼働状況の役のパネルが、アークリアクターの周りに並んでいるか（1025px 以上）。並んでいれば、役のパネルの位置
        const crew = core.querySelector('.hud-crew');
        let orbit = null;
        if (crew && getComputedStyle(crew).position === 'absolute') {
            const at = (key) => {
                const r = crew.querySelector(`.hud-crew-panel[data-crew="${key}"]`).getBoundingClientRect();

                return { left: r.left - box.left, right: r.right - box.left, top: r.top - box.top, bottom: r.bottom - box.top };
            };
            const area = crew.getBoundingClientRect();
            orbit = { left: area.left - box.left, right: area.right - box.left };
            ['plan', 'write', 'review', 'score', 'research', 'design', 'sync', 'talk'].forEach((key) => { orbit[key] = at(key); });
        }

        const tablet = orbit !== null && TABLET.matches;

        // 線は普段も薄く出すため、同じすき間を通る線（左右・上下で分けた組）が重ならないよう、組の中で少しずつずらす。
        // アークリアクターに近いパネルの線ほど、横の道はすき間の中心寄り・縦の道は外（列の近く）、遠いパネルの線ほど、横の道は外寄り・
        // 縦の道は内（輪の近く）を通す（こうすると、線どうしが交わらない）
        const lanes = new Map();
        if (orbit) {
            const groups = {};
            board.querySelectorAll(PANELS).forEach((panel) => {
                const r = panel.getBoundingClientRect();
                // 真ん中の列のパネル（定期実行）は、別の道（下の真ん中の列）を通るため、組に入れない
                if (r.left - box.left >= orbit.left - 1 && r.right - box.left <= orbit.right + 1) {
                    return;
                }
                const middle = r.top + r.height / 2 - box.top;
                const key = (r.left + r.width / 2 - box.left < cx ? 'left' : 'right') + (middle < cy ? '-upper' : '-lower');
                (groups[key] = groups[key] || []).push({ panel, far: Math.abs(middle - cy) });
            });
            Object.values(groups).forEach((list) => {
                list.sort((a, b) => a.far - b.far).forEach((item, j) => lanes.set(item.panel, { j, n: list.length }));
            });
        }

        board.querySelectorAll(PANELS).forEach((panel) => {
            const rect = panel.getBoundingClientRect();
            const left = rect.left + rect.width / 2 - box.left < cx;

            // 下に並ぶとき（1025〜1279px）：アークリアクターの真下のパネル（定期実行。横幅いっぱい）へは、真下にまっすぐ下りる
            if ((!orbit || tablet) && rect.top - box.top >= ring.bottom - box.top && rect.left - box.left < cx && rect.right - box.left > cx) {
                const by = rect.top - box.top;
                const bd = `M${point(cx, cy + radius)} L${point(cx, by)}`;
                const bottomGroup = element('g', { class: 'hud-connector', 'data-state': panel.dataset.state || 'ok' });
                bottomGroup.append(
                    element('path', { class: 'hud-connector-line', d: bd }),
                    element('path', { class: 'hud-connector-flow', d: bd }),
                    element('circle', { class: 'hud-connector-start', cx: cx.toFixed(1), cy: (cy + radius).toFixed(1), r: 2.5 }),
                    element('circle', { class: 'hud-connector-end', cx: cx.toFixed(1), cy: by.toFixed(1), r: 3.5 }),
                );
                svg.append(bottomGroup);

                return;
            }

            // 真ん中の列（アークリアクターの上・下）のパネル：真上・真下の役のパネルと、斜めの役のパネルの間のすき間を縦に通り、
            // パネルの、アークリアクター側の縁に入る（左寄りのパネルは左のすき間、右寄りは右のすき間）
            if (orbit && rect.left - box.left >= orbit.left - 1 && rect.right - box.left <= orbit.right + 1) {
                const upper = rect.top + rect.height / 2 - box.top < cy;
                const leftSide = rect.left + rect.width / 2 - box.left < cx;
                const middle = upper ? orbit.plan : orbit.design;
                const diagonal = upper ? (leftSide ? orbit.talk : orbit.write) : (leftSide ? orbit.sync : orbit.score);
                const vx = leftSide ? (diagonal.right + middle.left) / 2 : (middle.right + diagonal.left) / 2;
                const vsy = cy + (upper ? -1 : 1) * Math.sqrt(Math.max(0, radius * radius - (vx - cx) * (vx - cx)));
                const vey = upper ? rect.bottom - box.top : rect.top - box.top;
                const vd = `M${point(vx, vsy)} L${point(vx, vey)}`;
                const centerGroup = element('g', { class: 'hud-connector', 'data-state': panel.dataset.state || 'ok' });
                centerGroup.append(
                    element('path', { class: 'hud-connector-line', d: vd }),
                    element('path', { class: 'hud-connector-flow', d: vd }),
                    element('circle', { class: 'hud-connector-start', cx: vx.toFixed(1), cy: vsy.toFixed(1), r: 2.5 }),
                    element('circle', { class: 'hud-connector-end', cx: vx.toFixed(1), cy: vey.toFixed(1), r: 3.5 }),
                );
                svg.append(centerGroup);

                return;
            }

            // iPad の幅（役のパネルが上下に4つずつ）の左右の列のパネル：上の4つと下の4つの間（アークリアクターの横）を横に進み、
            // 輪と列の間を縦に進んで、パネルの縁に横から届く。アークリアクターに近いパネルほど、横の道は中心寄り・縦の道は外を通す（線どうしが交わらない）
            if (tablet) {
                const upper = rect.top + rect.height / 2 - box.top < cy;
                const { j, n } = lanes.get(panel) || { j: 0, n: 1 };
                const gapY = cy + (upper ? -1 : 1) * (8 + j * 7);
                const lane = left ? orbit.left - 8 - (n - 1 - j) * 6 : orbit.right + 8 + (n - 1 - j) * 6;
                const ox = left ? rect.right - box.left : rect.left - box.left;
                const oy = Math.max(rect.top - box.top + 20, Math.min(rect.bottom - box.top - 20, gapY));
                const tsx = cx + (left ? -1 : 1) * Math.sqrt(Math.max(0, radius * radius - (gapY - cy) * (gapY - cy)));
                const td = `M${point(tsx, gapY)} L${point(lane, gapY)} L${point(lane, oy)} L${point(ox, oy)}`;
                const tabletGroup = element('g', { class: 'hud-connector', 'data-state': panel.dataset.state || 'ok' });
                tabletGroup.append(
                    element('path', { class: 'hud-connector-line', d: td }),
                    element('path', { class: 'hud-connector-flow', d: td }),
                    element('circle', { class: 'hud-connector-start', cx: tsx.toFixed(1), cy: gapY.toFixed(1), r: 2.5 }),
                    element('circle', { class: 'hud-connector-end', cx: ox.toFixed(1), cy: oy.toFixed(1), r: 3.5 }),
                );
                svg.append(tabletGroup);

                return;
            }

            // 左右の列のパネル（役のパネルがアークリアクターの周りに並ぶとき）：横のパネル（調査・検閲。D-211-02 で同期・調査・作図の位置を入れ替えた）と斜めのパネルの間のすき間を通る。
            // アークリアクターの縁 → すき間の内の端 → すき間を横に進み、輪の外へ → 輪と列の間を縦に進む → パネルの縁へ横に
            if (orbit) {
                const upper = rect.top + rect.height / 2 - box.top < cy;
                const side = left ? orbit.research : orbit.review;
                const diagonal = left ? (upper ? orbit.talk : orbit.sync) : (upper ? orbit.write : orbit.score);
                const { j, n } = lanes.get(panel) || { j: 0, n: 1 };
                const shift = (j - (n - 1) / 2) * 6;
                const gapY = upper ? (diagonal.bottom + side.top) / 2 - shift : (side.bottom + diagonal.top) / 2 + shift;
                const gx = left ? side.right + 6 : side.left - 6;
                const lane = left ? orbit.left - 8 - (n - 1 - j) * 6 : orbit.right + 8 + (n - 1 - j) * 6;
                const ox = left ? rect.right - box.left : rect.left - box.left;
                const oy = Math.max(rect.top - box.top + 20, Math.min(rect.bottom - box.top - 20, gapY));
                const angle = Math.atan2(gapY - cy, gx - cx);
                const osx = cx + radius * Math.cos(angle);
                const osy = cy + radius * Math.sin(angle);
                const od = `M${point(osx, osy)} L${point(gx, gapY)} L${point(lane, gapY)} L${point(lane, oy)} L${point(ox, oy)}`;
                const orbitGroup = element('g', { class: 'hud-connector', 'data-state': panel.dataset.state || 'ok' });
                orbitGroup.append(
                    element('path', { class: 'hud-connector-line', d: od }),
                    element('path', { class: 'hud-connector-flow', d: od }),
                    element('circle', { class: 'hud-connector-start', cx: osx.toFixed(1), cy: osy.toFixed(1), r: 2.5 }),
                    element('circle', { class: 'hud-connector-end', cx: ox.toFixed(1), cy: oy.toFixed(1), r: 3.5 }),
                );
                svg.append(orbitGroup);

                return;
            }

            // 下に並ぶとき：パネルの、アークリアクター側の縁の、見出しの高さ
            const ex = (left ? rect.right : rect.left) - box.left;
            const ey = rect.top - box.top + Math.min(28, rect.height / 2);

            // 外枠の縁の、パネルの方向の点
            const angle = Math.atan2(ey - cy, ex - cx);
            const sx = cx + radius * Math.cos(angle);
            const sy = cy + radius * Math.sin(angle);

            // 斜め（45°）に出て、パネルの高さで横に折れる。届かない場合は、途中で折れる
            const direction = left ? -1 : 1;
            const reach = Math.abs(ex - sx) * 0.6;
            const kx = sx + direction * Math.min(Math.abs(ey - sy), reach);
            const ky = Math.abs(ey - sy) <= reach ? ey : sy + Math.sign(ey - sy) * reach;
            const d = `M${point(sx, sy)} L${point(kx, ky)} L${point(kx + (ex - kx) * 0.15, ey)} L${point(ex, ey)}`;

            const group = element('g', { class: 'hud-connector', 'data-state': panel.dataset.state || 'ok' });
            group.append(
                element('path', { class: 'hud-connector-line', d }),
                element('path', { class: 'hud-connector-flow', d }),
                element('circle', { class: 'hud-connector-start', cx: sx.toFixed(1), cy: sy.toFixed(1), r: 2.5 }),
                element('circle', { class: 'hud-connector-end', cx: ex.toFixed(1), cy: ey.toFixed(1), r: 3.5 }),
            );
            svg.append(group);
        });
    }

    function init() {
        const board = document.querySelector('.hud-board');
        const svg = board && board.querySelector('.hud-connectors');
        if (!svg) {
            return;
        }

        // マウスを乗せているパネル（線は描き直すと作り直されるため、何番目かで覚えておく）
        let activeIndex = -1;
        const panels = () => Array.from(board.querySelectorAll(PANELS));
        const applyActive = () => {
            const flowing = !window.BlogOSAnimations || window.BlogOSAnimations.on('connectors');
            svg.querySelectorAll('.hud-connector').forEach((group, index) => {
                group.classList.toggle('is-active', index === activeIndex);
                group.classList.toggle('is-flowing', index === activeIndex && flowing);
            });
        };
        const setActive = (index) => {
            if (index === activeIndex) {
                return;
            }
            const changed = (activeIndex === -1) !== (index === -1);
            activeIndex = index;
            applyActive();
            if (changed) {
                document.dispatchEvent(new CustomEvent('blogos:panel-hover', { detail: { active: index !== -1 } }));
            }
        };
        // ワイドモニターの幅の詳細のパネル（data-detail-of。js/dashboard/details.js）は、もとのパネルとして扱う（D-208-05）
        const panelIndexOf = (node) => {
            const detail = node instanceof Element ? node.closest('[data-detail-of]') : null;
            const panel = detail ? board.querySelector(`.hud-${detail.dataset.detailOf}-panel`) : (node instanceof Element ? node.closest(PANELS) : null);

            return panel && board.contains(panel) ? panels().indexOf(panel) : -1;
        };

        // パネルの中身は、同期の状態の更新で入れ替わることがあるため、枠でまとめて受ける
        // ・マウス：乗せている間だけ
        // ・指（iPad など）：触ったパネルを選んだ状態にし、指を離しても保つ。ほかのパネルを触ると切り替え、パネルの外を触ると外す（D-73-03）
        //   （指で触ると、触れている間だけ「乗せている」扱いになり、離すと「外れた」扱いになるため）
        let lastInput = 'mouse';
        board.addEventListener('pointerover', (event) => {
            if (event.pointerType !== 'touch') {
                setActive(panelIndexOf(event.target));
            }
        });
        board.addEventListener('pointerleave', (event) => {
            if (event.pointerType !== 'touch') {
                setActive(-1);
            }
        });
        document.addEventListener('pointerdown', (event) => {
            lastInput = event.pointerType === 'touch' ? 'touch' : 'mouse';
            if (event.pointerType === 'touch') {
                setActive(panelIndexOf(event.target));
            }
        }, true);
        document.addEventListener('keydown', () => { lastInput = 'keyboard'; }, true);
        // キーボードで選んでいる間（指で触った後に、リンクに移る選択の変化では、選んだ状態を変えない）
        board.addEventListener('focusin', (event) => {
            if (lastInput !== 'touch') {
                setActive(panelIndexOf(event.target));
            }
        });
        board.addEventListener('focusout', (event) => {
            if (lastInput !== 'touch') {
                setActive(panelIndexOf(event.relatedTarget));
            }
        });
        document.addEventListener('blogos:animations', applyActive);

        const redraw = () => window.requestAnimationFrame(() => {
            draw(board, svg);
            applyActive();
        });

        redraw();
        // 大きさの変化（画面の幅・書体の読み込み・パネルの中身）で描き直す
        new ResizeObserver(redraw).observe(board);
        WIDE.addEventListener('change', redraw);
        TABLET.addEventListener('change', redraw);
        // 右パネルを閉じて、アークリアクターが真ん中に戻ったとき（js/script.js。D-198）
        document.addEventListener('blogos:reactor-placed', redraw);
        if (document.fonts) {
            document.fonts.ready.then(redraw);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
