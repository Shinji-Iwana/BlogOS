/**
 * ==========================================================
 * blogos.js
 * ----------------------------------------------------------
 * どのテーマでも読み込む、共通の画面の JavaScript（D-50）。
 *
 * ■ メニューバー（D-56）
 * ・1つを開いたら他を閉じ、メニューの外を押したとき・Esc で閉じる。
 *
 * ■ 説明のツールチップ（D-61-02）
 * ・data-tip を付けた「?」（partials/tip）に、説明を出す（下の「説明のツールチップ」）。
 *
 * ■ 画面のパネル（D-59）
 * ・トップページのリンク・メニューと、声で開く画面を、画面を移らずに横から出るパネルに表示する（下の「画面のパネル」）。
 * ・window.BlogOS.openScreen(url)・closeScreen()・reloadWhenIdle() を、voice.js などから使う。
 *
 * ■ 表を横スクロールなしで見せる
 * ・一覧の表（table.data）は、まず画面の幅に収める（セルの中の長い英数字も折り返す。public/css/blogos.css）。
 * ・それでも収まらない表と、列が細くなりすぎる表（見出しが1文字ずつ縦に並ぶ）は、
 *   行ごとのカードの形（table.data.stacked。各セルの前に列の見出しを出す）に切り替える。
 * ・表示した後に測り、画面の大きさが変わったとき・折りたたみ（details）を開いたときに測り直す。
 *
 * ■ 数字と単位（D-213-04）
 * ・数字と単位だけの文字（143.3 MB・¥87・45件など）は、単位を少し小さくする（下の「数字と単位」）。
 *
 * ■ 一覧のページ送り（D-215）
 * ・共通の一覧のページ送り（partials/list/pager）は、画面全体を読み込み直さず、一覧の「全○件」・表・ページ送りだけを入れ替える（下の「一覧のページ送り」）。
 *
 * ■ 表の値がないセル（D-153-13）
 * ・全ての表で、空白だけのセルに cell-empty を付ける（CSS が薄い「-」を出す。中が全く空のセルは CSS の :empty で出す）。
 * ==========================================================
 */

(function () {
    'use strict';

    // 見出しのセルが、この幅（文字の大きさの何倍か。約2文字）より細くなったら「細くなりすぎ」とする（見出しが1〜2文字ずつ縦に並ぶ）
    const MIN_HEADER_EM = 2.2;

    // 見出しのセルが、この行数より多く折れたら「細くなりすぎ」とする（例：「ステータス」が1文字ずつ縦に並ぶ）
    const MAX_HEADER_LINES = 3;

    // この文字数より長い文章のセルが、この幅（文字の大きさの何倍か。約6文字）より細くなったら「細くなりすぎ」とする（D-111-01）
    const LONG_TEXT = 20;
    const MIN_TEXT_EM = 6;

    /**
     * 列の見出しの行（thead の最後の行。thead がなければ、th だけの最初の行）
     */
    function headerRow(table) {
        if (table.tHead && table.tHead.rows.length > 0) {
            return table.tHead.rows[table.tHead.rows.length - 1];
        }

        const first = table.rows[0];
        if (first && table.rows.length > 1 && first.cells.length > 1 && Array.from(first.cells).every((cell) => cell.tagName === 'TH')) {
            return first;
        }

        return null;
    }

    /**
     * 各セルに、列の見出し（data-label）を付ける。カードの形で、値の前に出す
     */
    function label(table) {
        if (table.dataset.labeled) {
            return;
        }
        table.dataset.labeled = '1';

        const header = headerRow(table);
        if (!header) {
            return;
        }
        // 列の見出しの行は中央揃え（D-118-01。public/css/blogos.css）
        header.classList.add('table-header-row');

        // 見出しの行の colspan を広げて、列ごとの見出しにする
        const labels = [];
        Array.from(header.cells).forEach((cell) => {
            for (let i = 0; i < (cell.colSpan || 1); i++) {
                labels.push(cell.textContent.trim().replace(/\s+/g, ' '));
            }
        });

        Array.from(table.tBodies).forEach((body) => {
            Array.from(body.rows).forEach((row) => {
                if (row === header) {
                    return;
                }
                let column = 0;
                Array.from(row.cells).forEach((cell) => {
                    if (labels[column] && !cell.hasAttribute('data-label')) {
                        cell.setAttribute('data-label', labels[column]);
                    }
                    column += cell.colSpan || 1;
                });
            });
        });

        if (!table.tHead && header) {
            header.classList.add('stacked-header');
        }
    }

    // 中身が日時・日付・時刻だけのセル（D-111-01・D-153-14）。例：2026-11-22 12:34:56・2026-11-22 12:34・11-22 12:34・2026-11-22・12:34:56
    const DATE_TIME = /^(\d{4}[-\/]\d{2}[-\/]\d{2}|\d{2}-\d{2})[ T](\d{1,2}:\d{2}(?::\d{2})?)$/;
    const DATE_ONLY = /^\d{4}[-\/]\d{2}[-\/]\d{2}$/;
    const TIME_ONLY = /^\d{1,2}:\d{2}(?::\d{2})?$/;

    /**
     * 表のセルの日時（日時・日付だけ・時刻だけ）は、1行で、折り返さずに出す（D-153-14。以前の、一覧の表は日付と時刻の2行にする D-111-01 はやめた）。
     * 全ての表（一覧・詳細の「項目名と値」の表）で同じ。数字は同じ幅で出す。
     * セルの中身が日時だけ（リンクなど1つの要素で包んだものも含む）のときだけ変える。文章の中の日時は変えない
     */
    function dateTimes(table) {
        Array.from(table.tBodies).forEach((body) => {
            Array.from(body.rows).forEach((row) => {
                Array.from(row.cells).forEach((cell) => {
                    if (cell.dataset.dt || cell.querySelector('.dt')) {
                        return;
                    }
                    const text = cell.textContent.trim();
                    let target = cell;
                    if (cell.children.length === 1 && cell.children[0].textContent.trim() === text
                        && ['A', 'SPAN', 'STRONG', 'TIME'].includes(cell.children[0].tagName) && cell.children[0].children.length === 0) {
                        target = cell.children[0];
                    } else if (cell.children.length > 0) {
                        return;
                    }
                    if (!DATE_TIME.test(text) && !DATE_ONLY.test(text) && !TIME_ONLY.test(text)) {
                        return;
                    }

                    const box = document.createElement('span');
                    box.className = 'dt';
                    box.textContent = text;
                    target.textContent = '';
                    target.appendChild(box);
                    cell.dataset.dt = '1';
                    cell.classList.add('cell-dt');
                });
            });
        });
    }

    // 中身が ID（番号）だけのセル（D-116-01）。例：194・#181
    const ID_VALUE = /^#?\d+$/;
    // 中身が金額だけのセル（D-116-01）。例：$0.1・$1,234.5678・¥1,234・＋ $0.20・− $0.2693・1,234円
    const MONEY_VALUE = /^(?:[+\-＋−▲▼]\s?)?(?:[$¥￥]\s?\d[\d,]*(?:\.\d+)?|\d[\d,]*(?:\.\d+)?\s?円)$/;
    // 中身が数値だけのセル（件数の「件」が付くものも。D-116-02）。例：2,801・0.000・-3・12件・2,801 件
    const NUMBER_VALUE = /^[+\-＋−]?\d[\d,]*(?:\.\d+)?(?:\s?件)?$/;
    // 中身がバージョンだけのセル（D-116-02）。例：13.43.0・8.4.28・v1.2.3・10.6.12-MariaDB
    const VERSION_VALUE = /^v?\d+(?:\.\d+)+(?:[-+][0-9A-Za-z.\-]+)?$/;
    // 中身が容量だけのセル（D-116-02）。例：717.8 KB・3.2 MB・9MB・512 B・1.2GiB
    const SIZE_VALUE = /^\d[\d,]*(?:\.\d+)?\s?(?:B|[KMGT]i?B|バイト)$/;
    // 中身が時間（秒数など）だけのセル（D-116-02）。例：6.7秒・18ms・84分24秒・1時間2分・3日
    const DURATION_VALUE = /^(?:\d[\d,]*(?:\.\d+)?\s?(?:ms|秒|分|時間|日))+$/;
    // 折り返さない値（D-116-01・D-116-02）
    const NOWRAP_VALUES = [ID_VALUE, MONEY_VALUE, NUMBER_VALUE, VERSION_VALUE, SIZE_VALUE, DURATION_VALUE];

    /**
     * 一覧の表（列の見出しの行がある表）の、中身が ID・金額・数値（件数）・バージョン・容量・時間だけのセルを、折り返さずに出す（D-116-01・D-116-02）。
     * セルの中身がそれらの値だけ（リンクなど1つの要素で包んだものも含む）のときだけ。文章の中の値は変えない。
     * 詳細画面の「項目名と値」の表（列の見出しの行がない）は、変えない
     */
    function noWraps(table) {
        if (headerRow(table) === null) {
            return;
        }
        Array.from(table.tBodies).forEach((body) => {
            Array.from(body.rows).forEach((row) => {
                Array.from(row.cells).forEach((cell) => {
                    if (cell.dataset.dt || cell.classList.contains('cell-nowrap')) {
                        return;
                    }
                    const text = cell.textContent.trim();
                    if (cell.children.length > 1 || (cell.children.length === 1
                        && (cell.children[0].textContent.trim() !== text || !['A', 'SPAN', 'STRONG', 'CODE'].includes(cell.children[0].tagName) || cell.children[0].children.length > 0))) {
                        return;
                    }
                    if (NOWRAP_VALUES.some((pattern) => pattern.test(text))) {
                        cell.classList.add('cell-nowrap');
                    }
                });
            });
        });
    }

    /**
     * 表が、置かれている場所の幅に収まっているか（列が細くなりすぎていないかも見る）
     */
    function fits(table) {
        const box = table.parentElement;
        const style = window.getComputedStyle(box);
        const available = box.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
        if (table.scrollWidth > available + 1) {
            return false;
        }

        const header = headerRow(table);
        if (!header) {
            return true;
        }
        const fontSize = parseFloat(window.getComputedStyle(table).fontSize);
        const minWidth = fontSize * MIN_HEADER_EM;

        if (Array.from(header.cells).some((cell) => cell.textContent.trim().length > 2
            && (cell.getBoundingClientRect().width < minWidth || lines(cell) > MAX_HEADER_LINES))) {
            return false;
        }

        // 日時・ID・金額などの折り返さないセルがある表は、長い文章のセルが細くなりすぎていないかも見る（D-111-01・D-116）。
        // それらの列は細くならないため、ほかの列が細くなる。見出しが短い列（「名前」など）は、上の判定では見つからない
        if (!table.querySelector('.cell-dt, .cell-nowrap')) {
            return true;
        }
        const minTextWidth = fontSize * MIN_TEXT_EM;

        return !Array.from(table.tBodies).some((body) => Array.from(body.rows).some((row) => row !== header
            && Array.from(row.cells).some((cell) => cell.textContent.trim().length > LONG_TEXT
                && cell.getBoundingClientRect().width < minTextWidth)));
    }

    /**
     * セルの文字が何行に折れているか
     */
    function lines(cell) {
        const style = window.getComputedStyle(cell);
        const lineHeight = parseFloat(style.lineHeight) || parseFloat(style.fontSize) * 1.4;
        const height = cell.clientHeight - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom);

        return Math.round(height / lineHeight);
    }

    /**
     * 値がないセル（空白だけのセル）に cell-empty を付ける。CSS が薄い「-」を出す（全ての表。D-153-13）。
     * 中が全く空のセルは CSS の :empty で出すため、ここでは、空白・空の要素だけのセルを見る。
     * 入力欄・画像・アイコンなど、文字のない中身があるセルは、空にしない
     */
    function emptyCells() {
        document.querySelectorAll('table td').forEach((cell) => {
            const empty = cell.textContent.trim() === ''
                && !cell.querySelector('img, svg, input:not([type="hidden"]), select, textarea, button, canvas, video, iframe, progress, meter, object')
                && !Array.from(cell.querySelectorAll('*')).some((element) => {
                    const rect = element.getBoundingClientRect();

                    return rect.width > 0 && rect.height > 0;
                });
            cell.classList.toggle('cell-empty', empty);
        });
    }

    function layout() {
        emptyCells();
        const tables = Array.from(document.querySelectorAll('table.data'));
        tables.forEach(label);
        tables.forEach(dateTimes);
        tables.forEach(noWraps);

        // いったん表の形に戻してから測る
        tables.forEach((table) => table.classList.remove('stacked'));
        tables.forEach((table) => {
            // 閉じた折りたたみの中など、表示されていない表は測らない
            if (table.offsetParent === null) {
                return;
            }
            if (!fits(table)) {
                table.classList.add('stacked');
            }
        });
    }

    let timer = null;
    function relayout() {
        window.clearTimeout(timer);
        timer = window.setTimeout(() => window.requestAnimationFrame(layout), 100);
    }

    /**
     * 数字と単位（D-213-04・D-220-02）：数字と単位だけの文字（例：143.3 MB・¥87・$2.17・+ $0.20・45件・11位・1.72%・244ms・18 KiB）は、
     * 単位を span.num-unit に入れて、数字より少し小さくする（public/css/blogos.css）。全ての画面（どのテーマでも）。
     * ・文の中の数字（例：「（143.3MB / 上限 5,000MB）」）は、ここでは変えない（文字の全体が「数字と単位」のときだけ）。文の中の単位は、画面が App\Support\NumUnit::html で小さくする（D-217-01）。
     * ・SVG の中・入力欄・コードは変えない。後から差し込まれた部分（パネルの読み直し・10秒ごとの読み直しなど）も変える。
     * ・文字（textContent）は変えないため、表の並べ替えなどで読む値はそのまま
     */
    const UNIT_PREFIX = /^(\s*(?:[▲▼]\s?)?(?:[+\-−＋]\s?)?)([¥￥$＄])(\s?-?\d[\d,]*(?:\.\d+)?\s*)$/;
    const UNIT_SUFFIX = /^(\s*(?:[▲▼]\s?)?[+\-−]?\d[\d,]*(?:\.\d+)?\s?)(%|％|件|位|KiB|MiB|GiB|KB|MB|GB|ms)(\s*)$/;
    const UNIT_SKIP = 'script, style, textarea, option, title, code, pre, svg, [contenteditable], .num-unit';

    function unitText(node) {
        const parent = node.parentElement;
        if (!parent || parent.closest(UNIT_SKIP)) {
            return;
        }
        const text = node.nodeValue;
        const prefix = text.match(UNIT_PREFIX);
        const suffix = prefix ? null : text.match(UNIT_SUFFIX);
        const match = prefix || suffix;
        if (!match) {
            return;
        }
        const unit = document.createElement('span');
        unit.className = 'num-unit';
        unit.textContent = match[2];
        const fragment = document.createDocumentFragment();
        if (match[1] !== '') {
            fragment.appendChild(document.createTextNode(match[1]));
        }
        fragment.appendChild(unit);
        if (match[3] !== '') {
            fragment.appendChild(document.createTextNode(match[3]));
        }
        parent.replaceChild(fragment, node);
    }

    function units(root) {
        if (root.nodeType === Node.TEXT_NODE) {
            unitText(root);
            return;
        }
        if (root.nodeType !== Node.ELEMENT_NODE && root.nodeType !== Node.DOCUMENT_NODE) {
            return;
        }
        const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
            acceptNode: (node) => /\d/.test(node.nodeValue) ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT,
        });
        const nodes = [];
        while (walker.nextNode()) {
            nodes.push(walker.currentNode);
        }
        nodes.forEach(unitText);
    }

    function initUnits() {
        units(document.body);
        new MutationObserver((records) => {
            records.forEach((record) => record.addedNodes.forEach(units));
        }).observe(document.body, { childList: true, subtree: true });
    }

    function init() {
        initUnits();
        layout();
        window.addEventListener('resize', relayout);
        // 折りたたみを開いたとき（中の表を測る）
        document.addEventListener('toggle', relayout, true);
        if (document.fonts) {
            document.fonts.ready.then(relayout);
        }
    }

    /**
     * メニューバー（D-56）：1つを開いたら他を閉じ、メニューの外を押したら閉じる。
     * 同じ種類の中の下の階層（設定 → ブログ・Google など）も、1つを開いたら他を閉じる（D-167-03）。
     * 種類の並びは横にスクロールするため（D-167-02）、開いた項目は画面に対して置き（position: fixed。public/css/blogos.css）、
     * メニューバーの下・押した種類の左に合わせる（D-168-03）
     */
    function initMenu() {
        const groups = Array.from(document.querySelectorAll('.site-menu-group'));
        const place = (group) => {
            const nav = group.closest('.site-menu');
            const list = group.querySelector(':scope > .site-menu-links');
            if (!nav || !list) {
                return;
            }
            const top = nav.getBoundingClientRect().bottom;
            const left = group.querySelector(':scope > summary').getBoundingClientRect().left;
            const viewport = document.documentElement.clientWidth;
            list.style.top = top + 'px';
            // 画面の下に収まらない分は、項目の中でスクロールする（スマホ）
            list.style.setProperty('--menu-max-height', Math.max(160, window.innerHeight - top - 16) + 'px');
            // 画面の右からはみ出さないように寄せる
            list.style.left = Math.max(8, Math.min(left, viewport - list.offsetWidth - 8)) + 'px';
        };
        const placeOpen = () => groups.filter((group) => group.open).forEach(place);
        groups.forEach((group) => {
            group.addEventListener('toggle', () => {
                if (group.open) {
                    groups.filter((other) => other !== group).forEach((other) => { other.open = false; });
                    place(group);
                } else {
                    // 閉じたら、下の階層（AI など）も閉じる
                    group.querySelectorAll('details').forEach((details) => { details.open = false; });
                }
            });
            const subs = Array.from(group.querySelectorAll('.site-menu-sub > details'));
            subs.forEach((sub) => sub.addEventListener('toggle', () => {
                if (sub.open) {
                    subs.filter((other) => other !== sub).forEach((other) => { other.open = false; });
                }
            }));
        });
        document.querySelectorAll('.site-menu-scroll').forEach((scroller) => scroller.addEventListener('scroll', placeOpen, { passive: true }));
        window.addEventListener('resize', placeOpen);
        // ページをスクロールしたとき（ヘッダーが上に残らないテーマでは、メニューバーが動くため）
        window.addEventListener('scroll', placeOpen, { passive: true });
        document.addEventListener('click', (event) => {
            groups.filter((group) => group.open && ! group.contains(event.target)).forEach((group) => { group.open = false; });
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                groups.forEach((group) => { group.open = false; });
            }
        });
    }

    // ==========================================================
    // 画面のパネル（D-59）
    // ----------------------------------------------------------
    // トップページのリンク・メニュー（data-drawer-links の中）と、声で開く画面（voice.js）を、
    // 画面を移らずに、横から出るパネル（#screen-drawer）の中に表示する。画面を移ると声の会話が切れるため。
    // ・パネルの中の画面（is-embedded）は、ヘッダーとメニューを出さない。
    //   ほかのサイトへのリンクは新しいタブで開き、トップページへのリンクと Esc はパネルを閉じる。
    // ・ほかのサイトに開けない（画面のパネルは同じサイトの画面だけ）。
    // ・パネルを開いている間・声の会話中（body.voice-session）は、画面の読み込み直し（同期の終わりなど）を、終わるまで待つ。
    // ==========================================================

    // ・開く・閉じる・中の画面を移るときに、知らせを出す（テーマの JavaScript が、動きを付けるため。D-198）：
    //   blogos:screen-opening（開く前）・blogos:screen-opened（開いた後）・blogos:screen-closing（閉じる前）・blogos:screen-closed（閉じた後）・
    //   blogos:screen-leaving（中の画面を移り始めたとき。detail.direction＝fwd：進む・読み込み直す／back：戻る）

    // 画面のパネルの中か。アニメーションを見比べる画面の、縮めたトップページ（html の data-stage。D-198）は、ふつうの画面として扱う
    const embedded = window.self !== window.top && !document.documentElement.hasAttribute('data-stage');
    const BlogOS = window.BlogOS = window.BlogOS || {};
    const notify = (name, detail = {}) => document.dispatchEvent(new CustomEvent(name, { detail }));
    let drawer = null;
    let frame = null;
    let reloadPending = false;

    function isDrawerOpen() {
        return drawer !== null && drawer.classList.contains('is-open');
    }

    /**
     * 同じサイトの、ふつうに開くリンクか（ほかのサイト・ページ内・ダウンロード・新しいタブは除く）
     */
    function sameSiteUrl(link) {
        if (!link.href || link.target || link.hasAttribute('download') || link.dataset.modalOpen) {
            return null;
        }
        const url = new URL(link.href, window.location.href);
        if (url.origin !== window.location.origin || (url.hash && url.pathname === window.location.pathname)) {
            return null;
        }

        return url;
    }

    /**
     * パネルの上の端（ヘッダーとメニューの下。スクロールして見えなくなったら画面の上）
     */
    function placeDrawer() {
        const top = document.querySelector('.site-top');
        const offset = top ? Math.max(0, top.getBoundingClientRect().bottom) : 0;
        document.documentElement.style.setProperty('--drawer-top', offset + 'px');
    }

    // パネルの中で開いた画面の順番（パンくずリスト。D-75）：{ path, url, name }。パネルを開き直す・閉じると、始め直す
    let crumbs = [];
    let renderCrumbs = () => {};

    BlogOS.openScreen = function (url) {
        if (!drawer) {
            window.location.href = url;
            return;
        }
        const first = !isDrawerOpen();
        if (first) {
            notify('blogos:screen-opening');
        } else {
            BlogOS.screenLeaving('fwd');
        }
        placeDrawer();
        crumbs = [];
        renderCrumbs();
        // 中の画面が開くまで、パネルの中の画面の部分にロード中の表示を出す（中の画面が開いたら消す。下の frame の load。D-163-02・D-163-03）
        showDrawerLoading();
        frame.src = url;
        drawer.classList.add('is-open');
        drawer.setAttribute('aria-hidden', 'false');
        document.body.classList.add('drawer-open');
        if (first) {
            notify('blogos:screen-opened');
        }
    };

    /**
     * パネルの中の画面を、別の画面へ移し始めたとき（パネルの中の画面の側からも呼ぶ。下の showPageLoading）
     *
     * @param {'fwd'|'back'} direction fwd：進む・読み込み直す／back：戻る
     */
    BlogOS.screenLeaving = function (direction) {
        if (isDrawerOpen()) {
            notify('blogos:screen-leaving', { direction });
        }
    };

    BlogOS.closeScreen = function () {
        if (!isDrawerOpen()) {
            return;
        }
        notify('blogos:screen-closing');
        drawer.classList.remove('is-open');
        drawer.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('drawer-open');
        crumbs = [];
        renderCrumbs();
        hidePageLoading();
        notify('blogos:screen-closed');
        // 閉じ終わってから（テーマの閉じる動きは、長くて0.6秒）中身を消す（次に開いたとき、前の画面が一瞬見えないように）
        window.setTimeout(() => { if (!isDrawerOpen()) { frame.src = 'about:blank'; } }, 700);
        BlogOS.idle();
    };

    BlogOS.isScreenOpen = isDrawerOpen;

    /**
     * 画面を読み込み直す。パネルを開いている間・声の会話中は、終わるまで待つ（会話が切れないように）
     */
    BlogOS.reloadWhenIdle = function () {
        if (isDrawerOpen() || document.body.classList.contains('voice-session')) {
            reloadPending = true;
            return;
        }
        window.location.reload();
    };

    /**
     * パネルを閉じた・声の会話を終えたとき：待っていた読み込み直しをする
     */
    BlogOS.idle = function () {
        if (reloadPending && !isDrawerOpen() && !document.body.classList.contains('voice-session')) {
            window.location.reload();
        }
    };

    function initDrawer() {
        drawer = document.getElementById('screen-drawer');
        if (!drawer) {
            return;
        }
        frame = document.getElementById('screen-drawer-frame');
        const title = document.getElementById('screen-drawer-title');
        const full = document.getElementById('screen-drawer-full');
        const trail = document.getElementById('screen-drawer-crumbs');

        // パンくずリスト（D-75）：パネルの中で開いた画面の順番を出し、前の画面の名前を押すと、その画面に戻る（後ろの記録は消す）。
        // 最初の画面から出す。長くなったら（5画面以上）、最初の画面は残し、その後ろを「…」で省いて、最後の3画面を出す
        const CRUMB_MAX = 4;
        renderCrumbs = () => {
            if (!trail) {
                return;
            }
            trail.replaceChildren();
            trail.hidden = crumbs.length === 0;
            if (trail.hidden) {
                return;
            }
            const separate = () => {
                if (trail.childNodes.length > 0) {
                    const separator = document.createElement('span');
                    separator.className = 'screen-drawer-crumb-sep';
                    separator.setAttribute('aria-hidden', 'true');
                    separator.textContent = '›';
                    trail.append(separator);
                }
            };
            // 出す画面の番号（省くところは null＝「…」）
            const shown = crumbs.length > CRUMB_MAX
                ? [0, null, ...crumbs.map((crumb, index) => index).slice(crumbs.length - (CRUMB_MAX - 1))]
                : crumbs.map((crumb, index) => index);
            shown.forEach((index) => {
                separate();
                if (index === null) {
                    const more = document.createElement('span');
                    more.className = 'screen-drawer-crumb-more';
                    more.textContent = '…';
                    trail.append(more);

                    return;
                }
                const crumb = crumbs[index];
                if (index === crumbs.length - 1) {
                    const current = document.createElement('span');
                    current.className = 'screen-drawer-crumb is-current';
                    current.setAttribute('aria-current', 'page');
                    current.textContent = crumb.name;
                    trail.append(current);

                    return;
                }
                const link = document.createElement('a');
                link.className = 'screen-drawer-crumb';
                link.href = crumb.url;
                link.textContent = crumb.name;
                link.addEventListener('click', (event) => {
                    event.preventDefault();
                    // その画面に戻る（最後に見ていた状態。例：2ページ目）。後ろの記録は消す
                    crumbs = crumbs.slice(0, index + 1);
                    renderCrumbs();
                    BlogOS.screenLeaving('back');
                    // 戻る先の画面が開くまで、パネルの中の画面の部分にロード中の表示を出す（D-163-02・D-163-03）
                    showDrawerLoading();
                    frame.src = crumb.url;
                });
                trail.append(link);
            });
        };

        // パネルの中で画面を移ったら、題名と「全画面で開く」の行き先を合わせ、パンくずリストに加える
        frame.addEventListener('load', () => {
            // パネルを開いた・パンくずリストで戻ったときのロード中の表示は、中の画面が開いたら消す（D-163-02）
            hidePageLoading();
            if (!isDrawerOpen()) {
                return;
            }
            try {
                const doc = frame.contentDocument;
                const heading = doc.querySelector('main h1, main h2');
                // 見出しの中のツールチップの「?」（.tip）は、パネルの名前に入れない
                let name = doc.title;
                if (heading) {
                    const copy = heading.cloneNode(true);
                    copy.querySelectorAll('.tip').forEach((tip) => tip.remove());
                    name = copy.textContent.replace(/\s+/g, ' ').trim();
                }
                title.textContent = name;
                const location = frame.contentWindow.location;
                full.href = location.href;

                // 同じ画面の中の移動（絞り込み・ページ送り・確認済みにした後の読み込み直し）は、記録を増やさず、最後の状態に合わせる。
                // 前に開いた画面に、リンクで戻ったときは、その画面まで戻す
                const crumb = { path: location.pathname, url: location.href, name };
                const found = crumbs.findIndex((item) => item.path === crumb.path);
                if (found >= 0) {
                    crumbs = crumbs.slice(0, found);
                }
                crumbs.push(crumb);
                renderCrumbs();
            } catch (e) {
                title.textContent = '';
            }
        });
        document.getElementById('screen-drawer-close').addEventListener('click', BlogOS.closeScreen);

        // パネルの中の画面だけを読み込み直す（D-112-01）。今開いている画面を、もう一度開く
        // （送信した後の画面でも、送り直さない。題名・パンくずリストは、同じ画面なので増えない）
        const reload = document.getElementById('screen-drawer-reload');
        if (reload) {
            reload.addEventListener('click', () => {
                if (!isDrawerOpen()) {
                    return;
                }
                BlogOS.screenLeaving('fwd');
                // 読み込み直した画面が開くまで、パネルの中の画面の部分にロード中の表示を出す（D-163-03）
                showDrawerLoading();
                try {
                    frame.contentWindow.location.replace(frame.contentWindow.location.href);
                } catch (e) {
                    // 中の画面を読めないとき（別のサイトなど）は、パネルで開いた画面を開き直す
                    frame.src = frame.src;
                }
            });
        }

        document.addEventListener('click', (event) => {
            const link = event.target.closest('[data-drawer-links] a');
            if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
                return;
            }
            const url = sameSiteUrl(link);
            if (!url) {
                return;
            }
            event.preventDefault();
            const menu = link.closest('.site-menu-group');
            if (menu) {
                menu.open = false;
            }
            BlogOS.openScreen(url.href);
        });

        // Esc：パネルを閉じる（声の会話は続ける。voice.js は、閉じたときの Esc では会話を終えない）
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && isDrawerOpen()) {
                event.preventDefault();
                BlogOS.closeScreen();
            }
        });

        window.addEventListener('resize', placeDrawer);
        window.addEventListener('scroll', () => { if (isDrawerOpen()) { placeDrawer(); } }, { passive: true });
    }

    /**
     * パネルの中の画面：ほかのサイトへのリンクは新しいタブ、トップページへのリンクと Esc はパネルを閉じる
     */
    function initEmbedded() {
        const parent = window.parent.BlogOS;
        const home = document.querySelector('.site-title');
        const homePath = home ? new URL(home.href).pathname : null;

        document.addEventListener('click', (event) => {
            const link = event.target.closest('a[href]');
            if (!link || event.defaultPrevented) {
                return;
            }
            const url = new URL(link.href, window.location.href);
            if (url.origin !== window.location.origin) {
                link.target = '_blank';
                link.rel = 'noopener';
            } else if (url.pathname === homePath && parent && parent.closeScreen && !link.target) {
                event.preventDefault();
                parent.closeScreen();
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !event.defaultPrevented && parent && parent.closeScreen) {
                parent.closeScreen();
            }
        });
    }

    function initScreens() {
        if (embedded) {
            try {
                initEmbedded();
            } catch (e) {
                // ほかのサイトの中に入れられた場合（ふつうは X-Frame-Options で表示されない）は何もしない
            }
        } else {
            initDrawer();
        }
    }

    // ==========================================================
    // ポップアップ（.site-modal）を出す・消す（D-198）
    // ----------------------------------------------------------
    // 開く・閉じる場所（layouts/header の共通の処理・ブログの切り替え・一覧の選ぶポップアップ・お知らせ）は、全てこの2つを使う。
    // 開いたら blogos:modal-open、閉じる前に blogos:modal-closing を知らせる（detail.modal）。
    // テーマの JavaScript が、閉じる動きを付けるときは、blogos:modal-closing を止めて（preventDefault）、動きが終わってから自分で消す
    // ==========================================================
    BlogOS.openModal = function (modal) {
        modal.style.display = 'block';
        notify('blogos:modal-open', { modal });
    };

    BlogOS.closeModal = function (modal) {
        if (modal.style.display !== 'block') {
            return;
        }
        if (document.dispatchEvent(new CustomEvent('blogos:modal-closing', { detail: { modal }, cancelable: true }))) {
            modal.style.display = 'none';
        }
    };

    // ==========================================================
    // 説明のツールチップ（D-61-02。resources/views/partials/tip）
    // ----------------------------------------------------------
    // data-tip を付けた要素（「?」）に、マウスを乗せる・Tab で選ぶ・押すと、説明を出す。
    // ポップアップの中でも切れないよう、画面に固定した1つの枠（.tip-box）に出し、画面からはみ出さない位置に置く。
    // 外を押す・Esc・スクロールで消す。「?」を押しても、項目（ラジオボタンなど）は選ばない。
    // ==========================================================

    function initTips() {
        let box = null;

        const hide = () => {
            if (box) {
                box.hidden = true;
            }
        };

        const show = (tip) => {
            if (!box) {
                box = document.createElement('div');
                box.className = 'tip-box';
                box.setAttribute('role', 'tooltip');
                document.body.appendChild(box);
            }
            box.textContent = tip.dataset.tip;
            box.hidden = false;

            // 「?」の下（入らなければ上）に、画面の端から 8px 離して置く
            const rect = tip.getBoundingClientRect();
            const left = Math.min(Math.max(8, rect.left + rect.width / 2 - box.offsetWidth / 2), window.innerWidth - box.offsetWidth - 8);
            let top = rect.bottom + 6;
            if (top + box.offsetHeight > window.innerHeight - 8) {
                top = rect.top - box.offsetHeight - 6;
            }
            box.style.left = left + 'px';
            box.style.top = Math.max(8, top) + 'px';
        };

        const tipOf = (event) => (event.target instanceof Element ? event.target.closest('[data-tip]') : null);

        document.addEventListener('mouseover', (event) => { const tip = tipOf(event); if (tip) { show(tip); } });
        document.addEventListener('mouseout', (event) => { const tip = tipOf(event); if (tip && !tip.contains(event.relatedTarget)) { hide(); } });
        document.addEventListener('focusin', (event) => { const tip = tipOf(event); if (tip) { show(tip); } });
        document.addEventListener('focusout', (event) => { if (tipOf(event)) { hide(); } });
        document.addEventListener('click', (event) => {
            const tip = tipOf(event);
            if (tip) {
                // 項目（label の中のラジオボタンなど）を選ばない
                event.preventDefault();
                show(tip);
            } else {
                hide();
            }
        });
        document.addEventListener('keydown', (event) => {
            const tip = tipOf(event);
            if (tip && (event.key === 'Enter' || event.key === ' ')) {
                event.preventDefault();
                show(tip);
            } else if (event.key === 'Escape') {
                hide();
            }
        });
        window.addEventListener('scroll', hide, true);
        window.addEventListener('resize', hide);
    }

    // ==========================================================
    // 画面を移るときのロード中の表示（D-163-01。見た目は public/css/blogos.css の .page-loading）
    // ----------------------------------------------------------
    // ・出す：同じサイトの別の画面へ移るリンクを、そのまま押したとき。フォームを送ったとき（検索・ポップアップの登録・更新など。
    //   form.submit() で送るものも）。押してすぐに出す。
    // ・出さない：別のタブで開くリンク（target）・ダウンロード（download）・同じ画面の中の移動（#…）・ほかのサイト・
    //   Ctrl／⌘／Shift／Alt を押しながら・中ボタン・ほかの処理が止めたもの（画面のパネルで開くリンク・ポップアップを開く・
    //   送る前の確認で「キャンセル」・data-no-loading を付けたもの）。
    //   ほかの処理の後に決めるため、document ではなく window で受ける（document の処理が先に動く）。
    // ・消す：移る先の画面が開いたとき（画面が置き換わる）。ブラウザの「戻る」で戻ったとき（pageshow）。
    //   画面が移らないまま2分たったとき（念のため。AI の実行など時間のかかる処理の途中では消さないよう長めに）。
    // ・画面のパネル（トップページのリンクで開く・パンくずリストで戻る・読み込み直す）は、パネルの処理（BlogOS.openScreen・
    //   パンくずリストのリンク・読み込み直すアイコン）が、パネルの中の画面の部分（iframe の上）だけに出す（パネルの中の画面で
    //   リンクを押したときと同じ範囲。showDrawerLoading）。パネルの中の画面が開いたら（frame の load）・パネルを閉じたら消す（D-163-02・D-163-03）。
    // ・中身：出すたびに入れる。テーマが BlogOS.loadingMarkup() を用意していれば、その中身（ironman は、選んだ種類の表示。D-201）。なければ回る輪。
    // ・BlogOS.showPageLoading()・hidePageLoading()：ロード中の表示を見比べる画面（public/js/animation-compare.js）から出す・消す。
    // ==========================================================
    const PAGE_LOADING_TIMEOUT = 120000;
    // 出す先（document.body：画面全体。画面のパネル：パネルの中の画面の部分）=> 表示の要素
    const pageLoadings = new Map();
    let pageLoadingTimer = null;
    // 回る輪（テーマの JavaScript からも使う。D-198）
    BlogOS.loadingSpinner = '<svg class="page-loading-spinner" viewBox="0 0 64 64" fill="none" aria-hidden="true">'
        + '<circle cx="32" cy="32" r="28" stroke="#4fd3ff" stroke-opacity=".18" stroke-width="3"/>'
        + '<circle class="ring-outer" cx="32" cy="32" r="28" stroke="#4fd3ff" stroke-width="3" stroke-linecap="round" stroke-dasharray="58 118"/>'
        + '<circle class="ring-inner" cx="32" cy="32" r="19" stroke="#66d9ff" stroke-width="3.5" stroke-dasharray="4 3"/>'
        + '<circle class="core" cx="32" cy="32" r="6" fill="#dcf8ff"/>'
        + '</svg>';

    function pageLoadingElement(container) {
        if (!pageLoadings.has(container)) {
            const element = document.createElement('div');
            element.className = container === document.body ? 'page-loading' : 'page-loading page-loading-inner';
            element.setAttribute('role', 'status');
            element.setAttribute('aria-label', '読み込み中');
            container.appendChild(element);
            pageLoadings.set(container, element);
        }

        return pageLoadings.get(container);
    }

    function showPageLoading(container = document.body) {
        const element = pageLoadingElement(container);
        if (!element.classList.contains('is-active')) {
            element.innerHTML = typeof BlogOS.loadingMarkup === 'function' ? BlogOS.loadingMarkup() : BlogOS.loadingSpinner;
        }
        element.classList.add('is-active');
        clearTimeout(pageLoadingTimer);
        pageLoadingTimer = setTimeout(hidePageLoading, PAGE_LOADING_TIMEOUT);
        // パネルの中の画面を移るときは、パネルの側にも知らせる（画面を移る動きを付けるため。D-198）
        if (embedded && container === document.body) {
            try {
                window.parent.BlogOS.screenLeaving('fwd');
            } catch (e) {
                // ほかのサイトの中に入れられた場合は、何もしない
            }
        }
    }

    /**
     * 画面のパネルの中の画面の部分（パネルの見出しの行・パンくずリストの下）だけに出す（D-163-03）
     */
    function showDrawerLoading() {
        const element = pageLoadingElement(drawer);
        element.style.top = frame.offsetTop + 'px';
        showPageLoading(drawer);
    }

    function hidePageLoading() {
        clearTimeout(pageLoadingTimer);
        pageLoadings.forEach((element) => element.classList.remove('is-active'));
    }

    BlogOS.showPageLoading = () => showPageLoading();
    BlogOS.hidePageLoading = hidePageLoading;

    function initPageLoading() {
        window.addEventListener('click', (event) => {
            if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
                return;
            }
            const link = event.target.closest ? event.target.closest('a[href]') : null;
            if (!link || link.closest('[data-no-loading]') || !sameSiteUrl(link)) {
                return;
            }
            showPageLoading();
        });

        window.addEventListener('submit', (event) => {
            const form = event.target;
            if (event.defaultPrevented || form.closest('[data-no-loading]')) {
                return;
            }
            // 押したボタンの formtarget も見る（別のタブに送るものは出さない）
            const target = (event.submitter && event.submitter.getAttribute('formtarget')) || form.getAttribute('target');
            if (target && target !== '_self') {
                return;
            }
            showPageLoading();
        });

        // form.submit() は submit を起こさないため、送る前に出す（選ぶ欄を変えたら送るものなど）
        const submit = HTMLFormElement.prototype.submit;
        HTMLFormElement.prototype.submit = function () {
            const target = this.getAttribute('target');
            if (!this.closest('[data-no-loading]') && (!target || target === '_self')) {
                showPageLoading();
            }

            return submit.call(this);
        };

        window.addEventListener('pageshow', hidePageLoading);
    }

    // ==========================================================
    // 一覧のページ送り（D-215）
    // ----------------------------------------------------------
    // ・共通の一覧のページ送り（partials/list/pager。.list-pager）のリンクを押すと、画面全体を読み込み直さず、
    //   次のページの画面をサーバーから読み、その一覧の「全○件」（.list-count）からページ送りまで（表・カードの並び）だけを入れ替える。
    //   ヘッダー・検索条件・ほかのパネルはそのまま。画面のスクロールの位置も動かさない（表の中のスクロールは1行目に戻す）。
    // ・読む間は、入れ替える部分の上にだけロード中の表示を出す（中身はテーマの BlogOS.loadingMarkup()。なければ回る輪）。
    //   ロード中の動きは、入れ替える部分の見えている所の真ん中に出す。
    // ・開いている画面の URL も、次のページの URL に変える（読み込み直す・パネルの「読み込み直す」でも同じページを開く）。
    //   ブラウザの履歴は増やさない（「戻る」は、今までどおり前の画面に戻る）。
    // ・入れ替えた後は、表の形を整え直し（日時・ID などを折り返さない・カードの形。上の layout）、知らせ blogos:list-replaced を出す
    //   （public/js/list-settings.js が表の高さ〈15行〉を測り直す）。
    // ・同じ画面の中の何番目のページ送りかで、読んだ画面の中の同じ一覧を探す。見つからない（ログインが切れた・エラーなど）・読めないときは、
    //   今までどおり画面ごと開く。data-list-reload を付けた一覧（ページの行のデータを画面のスクリプトが持つもの）も、画面ごと開く。
    // ==========================================================
    let listLoading = false;

    // ページ送りの一覧の、入れ替える部分（「全○件」からページ送りまでの、並んだ要素）。「全○件」がなければ null
    function listBlock(pager) {
        const block = [pager];
        let node = pager.previousElementSibling;
        while (node) {
            block.unshift(node);
            if (node.classList.contains('list-count')) {
                return block;
            }
            node = node.previousElementSibling;
        }

        return null;
    }

    // 入れ替える部分の上にだけ出すロード中の表示
    function showListLoading(block) {
        const parent = block[0].parentElement;
        if (window.getComputedStyle(parent).position === 'static') {
            parent.style.position = 'relative';
        }
        const first = block[0];
        const last = block[block.length - 1];
        const cover = document.createElement('div');
        cover.className = 'list-loading';
        cover.setAttribute('role', 'status');
        cover.setAttribute('aria-label', '読み込み中');
        cover.innerHTML = typeof BlogOS.loadingMarkup === 'function' ? BlogOS.loadingMarkup() : BlogOS.loadingSpinner;
        cover.style.top = first.offsetTop + 'px';
        cover.style.height = (last.offsetTop + last.offsetHeight - first.offsetTop) + 'px';
        parent.appendChild(cover);
        // ロード中の動きを、見えている所の真ん中に（上がヘッダーに隠れている・下が画面の外のときも）
        const box = cover.getBoundingClientRect();
        const top = document.querySelector('.site-top');
        const seenTop = Math.max(box.top, top && window.getComputedStyle(top).position !== 'static' ? top.getBoundingClientRect().bottom : 0);
        const seenBottom = Math.min(box.bottom, window.innerHeight);
        const mark = cover.firstElementChild;
        if (mark) {
            mark.style.marginTop = Math.max(0, (seenTop + seenBottom) / 2 - box.top - mark.getBoundingClientRect().height / 2) + 'px';
        }
        window.requestAnimationFrame(() => cover.classList.add('is-active'));

        return cover;
    }

    async function loadListPage(pager, block, url) {
        listLoading = true;
        const index = Array.from(document.querySelectorAll('.list-pager')).indexOf(pager);
        const cover = showListLoading(block);
        url.hash = '';
        let next = null;
        try {
            const response = await fetch(url.href, { credentials: 'same-origin', headers: { Accept: 'text/html' } });
            const landed = new URL(response.url || url.href);
            if (response.ok && landed.pathname === url.pathname) {
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                const nextPager = page.querySelectorAll('.list-pager')[index];
                next = nextPager ? listBlock(nextPager) : null;
            }
        } catch (e) {
            next = null;
        }
        if (!next) {
            // 読めない・同じ一覧が見つからない：今までどおり、画面ごと開く
            showPageLoading();
            window.location.href = url.href;
            return;
        }

        const parent = block[0].parentElement;
        next.forEach((node) => parent.insertBefore(document.importNode(node, true), block[0]));
        block.forEach((node) => node.remove());
        parent.querySelectorAll('[data-list-scroll]').forEach((scroll) => { scroll.scrollTop = 0; });
        try {
            window.history.replaceState(window.history.state, '', url.href);
        } catch (e) {
            // URL を変えられないとき（念のため）は、そのまま
        }
        layout();
        notify('blogos:list-replaced', { container: parent });
        cover.classList.remove('is-active');
        window.setTimeout(() => cover.remove(), 200);
        listLoading = false;
    }

    function initListPaging() {
        document.addEventListener('click', (event) => {
            const link = event.target instanceof Element ? event.target.closest('.list-pager a[href]') : null;
            if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
                return;
            }
            const pager = link.closest('.list-pager');
            // 画面の中の表のページ送り（partials/list/sortable-table）は、URL の後ろに表の位置（#…）が付くため、sameSiteUrl ではなくここで見る
            const url = link.target || link.hasAttribute('download') ? null : new URL(link.href, window.location.href);
            if (url && url.origin !== window.location.origin) {
                return;
            }
            const block = url && !pager.closest('[data-list-reload]') ? listBlock(pager) : null;
            if (!block) {
                return;
            }
            event.preventDefault();
            if (!listLoading) {
                loadListPage(pager, block, url);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initMenu);
        document.addEventListener('DOMContentLoaded', initScreens);
        document.addEventListener('DOMContentLoaded', initTips);
        document.addEventListener('DOMContentLoaded', initPageLoading);
        document.addEventListener('DOMContentLoaded', initListPaging);
    } else {
        initMenu();
        initScreens();
        initTips();
        initPageLoading();
        initListPaging();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
