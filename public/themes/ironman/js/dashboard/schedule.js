/**
 * ==========================================================
 * dashboard/schedule.js
 * ----------------------------------------------------------
 * ironman のトップページの、定期実行のパネル（D-211-01）。
 *
 * ・中身（行の3つ・全体の数・判定）を、アークリアクター・AI の稼働状況と同じ 10秒ごとの読み直し（api.reactor.status の schedule。
 *   js/script.js が blogos:reactor-status で知らせる）で入れ替える。AI の稼働状況の同期と同じ時に、実行中・待機中が切り替わる
 * ・枠を流れる電気（.hud-panel-flow。js/script.js が置く）は残し、それ以外を入れ替える
 * ・選択中のブログの同期が終わったら（開始待ち・実行中 → どちらでもない）、結果を表示するため画面を読み込み直す
 *   （画面のパネル・声の会話中は、終わるまで待つ。D-01-05・D-59。以前は partials/sync-poll が、定期実行のパネルの同期の行で行っていた）
 *
 * 読み込み：themes/ironman/dashboard/index（ThemeService::assetUrl で更新日時を付ける）
 * ==========================================================
 */

(function () {
    'use strict';

    function start() {
        const panel = document.querySelector('.hud-board .hud-schedule-panel');
        if (!panel) {
            return;
        }
        let sync = panel.dataset.sync || 'idle';

        document.addEventListener('blogos:reactor-status', (event) => {
            const status = event.detail || {};
            const schedule = status.schedule;
            if (schedule && typeof schedule.html === 'string') {
                const flow = panel.querySelector(':scope > .hud-panel-flow');
                const holder = document.createElement('div');
                holder.innerHTML = schedule.html;
                panel.replaceChildren(...holder.childNodes);
                if (flow) {
                    panel.append(flow);
                }
                if (schedule.state) {
                    panel.dataset.state = schedule.state;
                }
            }

            if (typeof status.sync === 'string') {
                const finished = sync !== 'idle' && status.sync === 'idle';
                sync = status.sync;
                panel.dataset.sync = sync;
                if (finished) {
                    if (window.BlogOS && window.BlogOS.reloadWhenIdle) {
                        window.BlogOS.reloadWhenIdle();
                    } else {
                        window.location.reload();
                    }
                }
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
