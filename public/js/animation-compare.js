/**
 * 動きを種類ごとに並べて見比べる画面（resources/views/animations/compare。D-198）
 *
 * カードの中の、縮めたトップページ（iframe。animations/stage）を、全部そろえて動かす。動かし方は、本番と同じ処理
 * （BlogOS.openScreen・closeScreen・openModal・closeModal・showPageLoading・hidePageLoading と、リンク・パンくずリストを押す）。速さも実際と同じ。
 * data-cycle：open（右パネルを開く・閉じる）／nav（開いたまま、一覧 → 詳細 → 戻る）／modal（ポップアップを開く・閉じる）／loading（ロード中の表示を出す・消す。D-201）／none（何もしない。カードの中の動きだけを見る。D-202）
 */
(() => {
    'use strict';

    const board = document.querySelector('.animation-compare');
    if (!board) {
        return;
    }
    const [left, top, width] = board.dataset.view.split(',').map(Number);

    // カードの幅に合わせて縮める
    const resize = new ResizeObserver((entries) => entries.forEach(({ target }) => {
        target.firstElementChild.style.transform = `scale(${target.clientWidth / width}) translate(${-left}px, ${-top}px)`;
    }));

    // 待つ。タブを見ていない間は、見るまで止めておく
    const wait = async (ms) => {
        await new Promise((resolve) => { setTimeout(resolve, ms); });
        while (document.hidden) {
            await new Promise((resolve) => { document.addEventListener('visibilitychange', resolve, { once: true }); });
        }
    };

    const load = (stage) => new Promise((resolve) => {
        const frame = stage.firstElementChild;
        resize.observe(stage);
        const ready = () => {
            stage.classList.add('is-ready');
            resolve(frame.contentWindow);
        };
        const page = frame.contentDocument;
        if (page && page.readyState === 'complete' && page.URL !== 'about:blank') {
            ready();
        } else {
            frame.addEventListener('load', ready, { once: true });
        }
    });

    const cycles = {
        async open(stages) {
            for (;;) {
                stages.forEach((view) => view.BlogOS.openScreen(view.document.body.dataset.stageList));
                await wait(2600);
                stages.forEach((view) => view.BlogOS.closeScreen());
                await wait(1500);
            }
        },
        async nav(stages) {
            stages.forEach((view) => view.BlogOS.openScreen(view.document.body.dataset.stageList));
            await wait(2000);
            for (;;) {
                // まだ読み込めていないカードは、その回を飛ばす
                stages.forEach((view) => view.document.getElementById('screen-drawer-frame').contentDocument?.querySelector('[data-stage-next]')?.click());
                await wait(2300);
                stages.forEach((view) => view.document.querySelector('#screen-drawer-crumbs a')?.click());
                await wait(2300);
            }
        },
        // カードの中の動き（CSS）だけを見る（スコアの円グラフ。D-202）
        async none() {},
        async loading(stages) {
            for (;;) {
                stages.forEach((view) => view.BlogOS.showPageLoading());
                await wait(3200);
                stages.forEach((view) => view.BlogOS.hidePageLoading());
                await wait(900);
            }
        },
        async modal(stages) {
            for (;;) {
                stages.forEach((view) => view.BlogOS.openModal(view.document.getElementById('stage-modal')));
                await wait(2400);
                stages.forEach((view) => view.BlogOS.closeModal(view.document.getElementById('stage-modal')));
                await wait(1500);
            }
        },
    };

    (async () => {
        const stages = await Promise.all(Array.from(board.querySelectorAll('.animation-compare-stage'), load));
        await wait(800);
        await cycles[board.dataset.cycle](stages);
    })();
})();
