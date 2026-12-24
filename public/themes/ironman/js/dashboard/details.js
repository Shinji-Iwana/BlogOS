/**
 * トップページ（ironman）の、ワイドモニターの幅でだけ出す詳細のパネルと、もとのパネルとをつなぐ線（D-208-05）
 *
 * カテゴリ別 ― 記事ステータス／検索での結果 ― SEOスコア／流入元と人気の記事 ― アクセス解析／収益の推移 ― 収益サマリー
 * （詳細のパネルの data-detail-of が、もとのパネル（.hud-{名前}-panel）を指す）
 *
 * ・線の形は components/dashboard.css の線と同じ（普段は薄く）。もとのパネルの見出しの高さから出て、すき間の真ん中で上下に折れ、
 *   詳細のパネルの見出しの高さに入る。詳細のパネルが出ていない幅（css/components/dashboard-wide.css）では描かない
 * ・詳細のパネルにマウスを乗せている（指で触った）間：その線を明るくして電気を流し（アニメーションの設定 connectors で止めているときは流さない）、
 *   もとのパネルも乗せたときと同じにする（背景の光と枠を流れる電気：is-linked）。アークリアクターからもとのパネルへの線は、
 *   js/dashboard/connectors.js が、詳細のパネルをもとのパネルとして扱って明るくする
 * ・もとのパネルに乗せたときは、この線は流さない
 */
(function () {
    'use strict';

    const SVG_NS = 'http://www.w3.org/2000/svg';

    function element(name, attributes) {
        const node = document.createElementNS(SVG_NS, name);
        Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value));

        return node;
    }

    const point = (x, y) => `${x.toFixed(1)},${y.toFixed(1)}`;

    function init() {
        const board = document.querySelector('.hud-board');
        const svg = board && board.querySelector('.hud-detail-connectors');
        if (!svg) {
            return;
        }
        const pairs = Array.from(board.querySelectorAll('[data-detail-of]'))
            .map((detail) => ({ detail, main: board.querySelector(`.hud-${detail.dataset.detailOf}-panel`) }))
            .filter((pair) => pair.main);
        if (pairs.length === 0) {
            return;
        }

        let current = null;
        const apply = () => {
            const flowing = !window.BlogOSAnimations || window.BlogOSAnimations.on('connectors');
            svg.querySelectorAll('.hud-connector').forEach((group, index) => {
                group.classList.toggle('is-active', pairs[index] === current);
                group.classList.toggle('is-flowing', pairs[index] === current && flowing);
            });
            pairs.forEach((pair) => pair.main.classList.toggle('is-linked', pair === current));
        };

        const draw = () => {
            svg.replaceChildren();
            if (getComputedStyle(svg).display === 'none') {
                return;
            }
            const box = board.getBoundingClientRect();
            svg.setAttribute('viewBox', `0 0 ${box.width} ${box.height}`);
            pairs.forEach(({ detail, main }) => {
                const m = main.getBoundingClientRect();
                const d = detail.getBoundingClientRect();
                const left = d.right <= m.left;
                const sx = (left ? m.left : m.right) - box.left;
                const sy = m.top - box.top + Math.min(28, m.height / 2);
                const ex = (left ? d.right : d.left) - box.left;
                const ey = d.top - box.top + Math.min(28, d.height / 2);
                const mx = (sx + ex) / 2;
                const path = `M${point(sx, sy)} L${point(mx, sy)} L${point(mx, ey)} L${point(ex, ey)}`;
                const group = element('g', { class: 'hud-connector', 'data-state': detail.dataset.state || 'ok' });
                group.append(
                    element('path', { class: 'hud-connector-line', d: path }),
                    element('path', { class: 'hud-connector-flow', d: path }),
                    element('circle', { class: 'hud-connector-start', cx: sx.toFixed(1), cy: sy.toFixed(1), r: 2.5 }),
                    element('circle', { class: 'hud-connector-end', cx: ex.toFixed(1), cy: ey.toFixed(1), r: 3.5 }),
                );
                svg.append(group);
            });
            apply();
        };

        const setCurrent = (pair) => {
            if (pair !== current) {
                current = pair;
                apply();
            }
        };
        const pairOf = (node) => (node instanceof Element ? pairs.find((pair) => pair.detail.contains(node)) || null : null);

        // マウス：乗せている間だけ。指（iPad など）：触った詳細のパネルを選んだ状態にし、ほかを触ると外す（connectors.js と同じ）
        pairs.forEach((pair) => {
            pair.detail.addEventListener('pointerenter', (event) => {
                if (event.pointerType !== 'touch') {
                    setCurrent(pair);
                }
            });
            pair.detail.addEventListener('pointerleave', (event) => {
                if (event.pointerType !== 'touch' && current === pair) {
                    setCurrent(null);
                }
            });
        });
        document.addEventListener('pointerdown', (event) => {
            if (event.pointerType === 'touch') {
                setCurrent(pairOf(event.target));
            }
        }, true);
        board.addEventListener('focusin', (event) => setCurrent(pairOf(event.target)));
        board.addEventListener('focusout', (event) => setCurrent(pairOf(event.relatedTarget)));
        document.addEventListener('blogos:animations', apply);

        const redraw = () => window.requestAnimationFrame(draw);
        redraw();
        // 大きさの変化（画面の幅・書体の読み込み・カテゴリを開いたとき）で描き直す
        new ResizeObserver(redraw).observe(board);
        pairs.forEach((pair) => new ResizeObserver(redraw).observe(pair.detail));
        window.matchMedia('(min-width: 2000px)').addEventListener('change', redraw);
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
