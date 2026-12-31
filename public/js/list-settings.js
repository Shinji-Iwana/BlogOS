/*
 * 一覧の表示項目の設定（D-153。docs/BLOGOS_UI.md 3-9）の、画面の中の動き。
 *
 * 1. 表示項目のポップアップ（partials/list/settings-modal）：左右の表・→←↑↓・表示ラベル・検索可。「更新」で設定を JSON にして送る
 * 2. 条件パネル（partials/list/filter-panel）：複数選べる選ぶ欄と、選択のポップアップ（partials/list/pick-modal）
 * 3. 一覧の表（partials/list/list-panel・sortable-table）：高さは、どの表も「見出し1行＋折り返しのない1行×15行」に固定し、
 *    それを超える分は、表の中でスクロール（見出しは上に残す。D-153-12・D-192-01）
 *
 * ポップアップを開く・閉じるのは、共通の JavaScript（layouts/header。data-modal-open・data-modal-close）。
 */
(function () {
    'use strict';

    // 同じ画面で何度読んでも（一覧のパネルと、表だけの画面の部品の両方にあるとき）、動きを1回だけ付ける（D-216-01）
    if (window.BlogOSListSettingsLoaded) {
        return;
    }
    window.BlogOSListSettingsLoaded = true;

    const SEPARATOR = ' / ';
    // 一覧の表の高さ（折り返しのない1行の、この行数分。超える分は、表の中でスクロール）
    const ROWS = 15;
    const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    // 外せない項目（ID・変更履歴の更新日時）の鍵のアイコン
    const LOCK = '<span class="ls-lock" title="外せない項目" aria-label="外せない項目"><svg viewBox="0 0 24 24" width="13" height="13" fill="currentColor" aria-hidden="true"><path d="M12 1.5a5.5 5.5 0 0 0-5.5 5.5v3H5.8A1.8 1.8 0 0 0 4 11.8v9.4A1.8 1.8 0 0 0 5.8 23h12.4a1.8 1.8 0 0 0 1.8-1.8v-9.4a1.8 1.8 0 0 0-1.8-1.8h-.7V7A5.5 5.5 0 0 0 12 1.5Zm-3 5.5a3 3 0 0 1 6 0v3H9Zm3 6.2a2 2 0 0 1 1 3.73V19h-2v-2.07a2 2 0 0 1 1-3.73Z"/></svg></span>';

    // ------------------------------------------------------------------
    // 1. 表示項目のポップアップ
    // ------------------------------------------------------------------
    const setupSettings = function (modal) {
        const data = JSON.parse(modal.querySelector('[data-ls-data]').textContent);
        const items = new Map(data.items.map((item) => [item.key, item]));
        const sel = modal.querySelector('[data-ls-table]');
        const source = modal.querySelector('[data-ls-source]');
        const target = modal.querySelector('[data-ls-target]');
        const btn = (name) => modal.querySelector('[data-ls-' + name + ']');
        let shown = [];
        let selectedSource = null;
        let selectedTarget = null;

        sel.innerHTML = data.sources.map((s) => '<option value="' + esc(s.key) + '">' + esc(s.label) + '</option>').join('');

        const isFixed = (key) => items.get(key)?.fixed === true;
        const render = function () {
            const keys = shown.map((s) => s.key);
            const rest = data.items.filter((i) => i.source === sel.value && !keys.includes(i.key));
            if (!rest.some((i) => i.key === selectedSource)) {
                selectedSource = null;
            }
            source.innerHTML = rest.length
                ? rest.map((i) => '<tr data-key="' + esc(i.key) + '"' + (i.key === selectedSource ? ' class="is-selected"' : '') + '><td>' + esc(i.column) + '</td><td>' + esc(i.columnName) + '</td></tr>').join('')
                : '<tr><td colspan="2" class="text-muted">（全て表示項目に入っています）</td></tr>';
            target.innerHTML = shown.map((s, n) => {
                const i = items.get(s.key);
                return '<tr data-key="' + esc(s.key) + '"' + (s.key === selectedTarget ? ' class="is-selected"' : '') + '>'
                    + '<td>' + (i.fixed ? LOCK : '') + esc(i.qualified) + '</td><td>' + esc(i.name) + '</td>'
                    + '<td><input type="text" maxlength="50" data-label="' + n + '" value="' + esc(s.label || '') + '" placeholder="' + esc(i.name) + '" aria-label="表示ラベル"></td>'
                    // 条件パネルのない一覧（変更履歴パネル）は、検索可の欄を出さない
                    + (data.filterable ? '<td class="ls-check"><input type="checkbox" data-search="' + n + '"' + (s.search ? ' checked' : '') + (i.searchable ? '' : ' disabled title="検索に使えない項目"') + ' aria-label="検索可"></td>' : '') + '</tr>';
            }).join('');
            const index = keys.indexOf(selectedTarget);
            // 外せない項目（ID など）は一番上から動かさない（ほかの項目も、それより上には動かさない）
            let top = 0;
            while (top < shown.length && isFixed(shown[top].key)) {
                top++;
            }
            btn('add').disabled = selectedSource === null;
            btn('remove').disabled = selectedTarget === null || isFixed(selectedTarget);
            btn('up').disabled = index <= top || isFixed(selectedTarget);
            btn('down').disabled = index < 0 || index >= shown.length - 1 || isFixed(selectedTarget);
        };

        // 左右の表は、それぞれ1件だけ選べる（もう一度押すと外れる。表示ラベル・検索可の欄を押したときは、選ぶだけで外さない）
        source.addEventListener('click', (event) => {
            const tr = event.target.closest('tr[data-key]');
            if (!tr) {
                return;
            }
            selectedSource = selectedSource === tr.dataset.key ? null : tr.dataset.key;
            render();
        });
        target.addEventListener('click', (event) => {
            const tr = event.target.closest('tr[data-key]');
            if (!tr) {
                return;
            }
            if (event.target.matches('input')) {
                if (selectedTarget !== tr.dataset.key) {
                    selectedTarget = tr.dataset.key;
                    const label = event.target.dataset.label;
                    const search = event.target.dataset.search;
                    render();
                    if (label !== undefined) {
                        target.querySelector('[data-label="' + label + '"]').focus();
                    } else if (search !== undefined) {
                        target.querySelector('[data-search="' + search + '"]').focus();
                    }
                }
                return;
            }
            selectedTarget = selectedTarget === tr.dataset.key ? null : tr.dataset.key;
            render();
        });
        target.addEventListener('input', (event) => {
            if (event.target.dataset.label !== undefined) {
                shown[event.target.dataset.label].label = event.target.value;
            }
        });
        target.addEventListener('change', (event) => {
            if (event.target.dataset.search !== undefined) {
                shown[event.target.dataset.search].search = event.target.checked;
            }
        });
        sel.addEventListener('change', () => { selectedSource = null; render(); });
        // →（スマホは ↓）：左の表から右の表の一番下へ移す。移した項目を、右の表で選んだ状態にする
        btn('add').addEventListener('click', () => {
            if (!selectedSource) {
                return;
            }
            shown.push({ key: selectedSource, label: null, search: false });
            selectedTarget = selectedSource;
            selectedSource = null;
            render();
        });
        // ←（スマホは ↑）：右の表から外し、その項目のテーブルの一覧（左）に戻す
        btn('remove').addEventListener('click', () => {
            if (!selectedTarget || isFixed(selectedTarget)) {
                return;
            }
            const key = selectedTarget;
            shown = shown.filter((s) => s.key !== key);
            sel.value = items.get(key).source;
            selectedSource = key;
            selectedTarget = null;
            render();
        });
        const move = (d) => {
            const i = shown.findIndex((s) => s.key === selectedTarget);
            const j = i + d;
            if (i < 0 || j < 0 || j >= shown.length || isFixed(shown[j].key) || isFixed(shown[i].key)) {
                return;
            }
            [shown[i], shown[j]] = [shown[j], shown[i]];
            render();
        };
        btn('up').addEventListener('click', () => move(-1));
        btn('down').addEventListener('click', () => move(1));

        // 開くたびに、保存してある設定から始める
        const reset = () => {
            shown = data.settings.map((s) => ({ ...s }));
            sel.value = data.sources[0]?.key ?? '';
            selectedSource = null;
            selectedTarget = null;
            render();
        };
        document.querySelectorAll('[data-modal-open="' + modal.id + '"]').forEach((opener) => opener.addEventListener('click', reset));
        modal.querySelector('form').addEventListener('submit', () => {
            modal.querySelector('[data-ls-value]').value = JSON.stringify(shown);
        });
        reset();
    };

    // ------------------------------------------------------------------
    // 2. 条件パネル
    // ------------------------------------------------------------------
    // 複数選べる選ぶ欄：選んだものを「 / 」でつないで出す（選択肢と同じ形。値の英語の名前は薄い色。D-220-03）。一覧は、パネルの切り抜き（clip-path）に隠れないよう、開いている間だけ body の直下に移して出す
    const multiText = (box) => {
        const checked = [...box._list.querySelectorAll('input:checked')].map((c) => c.parentElement);
        const text = box.querySelector('.list-multi-text');
        text.replaceChildren();
        checked.forEach((label, index) => {
            if (index > 0) {
                text.append(SEPARATOR);
            }
            [...label.childNodes].filter((node) => node.nodeName !== 'INPUT').forEach((node) => text.append(node.cloneNode(true)));
        });
        if (!checked.length) {
            text.textContent = '（指定なし）';
        }
        text.classList.toggle('is-empty', !checked.length);
        box.title = checked.map((label) => label.textContent.replace(/\s+/g, ' ').trim()).join(SEPARATOR);
    };
    const openMulti = (box) => {
        const rect = box.querySelector('summary').getBoundingClientRect();
        const list = box._list;
        document.body.appendChild(list);
        list.classList.add('is-open');
        list.style.left = rect.left + 'px';
        list.style.top = (rect.bottom + 2) + 'px';
        list.style.width = rect.width + 'px';
    };
    const closeMulti = (box) => {
        if (box._list.parentElement !== box) {
            box._list.classList.remove('is-open');
            box.appendChild(box._list);
        }
        box.open = false;
    };
    const setupMulti = function (box) {
        box._list = box.querySelector('.list-multi-list');
        multiText(box);
        box._list.addEventListener('change', () => multiText(box));
        box.addEventListener('toggle', () => { if (box.open) { openMulti(box); } else { closeMulti(box); } });
    };
    document.addEventListener('click', (event) => document.querySelectorAll('.list-multi[open]').forEach((box) => {
        if (!box.contains(event.target) && !box._list.contains(event.target)) {
            closeMulti(box);
        }
    }));
    window.addEventListener('scroll', () => document.querySelectorAll('.list-multi[open]').forEach(closeMulti), { passive: true });

    // 選択のポップアップ
    const setupPick = function (modal) {
        const rows = modal.querySelector('[data-pick-rows]');
        const all = modal.querySelector('[data-pick-all]');
        const filter = modal.querySelector('[data-pick-filter]');
        let field = null;
        const visible = () => [...rows.querySelectorAll('tr')].filter((tr) => !tr.hidden);
        // 見出しのチェック：出ている行が全てチェック済みならチェック、一部なら「―」、なしなら空（AB）
        const update = () => {
            rows.querySelectorAll('tr').forEach((tr) => tr.classList.toggle('is-checked', tr.querySelector('input').checked));
            const list = visible();
            const on = list.filter((tr) => tr.querySelector('input').checked).length;
            all.checked = list.length > 0 && on === list.length;
            all.indeterminate = on > 0 && on < list.length;
            all.disabled = list.length === 0;
        };
        all.addEventListener('change', () => { visible().forEach((tr) => { tr.querySelector('input').checked = all.checked; }); update(); });
        // 名称で絞る：入れた文字を含む行だけを出す（隠した行のチェックは、そのまま残す）
        filter.addEventListener('input', () => {
            const q = filter.value.trim().toLowerCase();
            rows.querySelectorAll('tr').forEach((tr) => { tr.hidden = q !== '' && !tr.cells[1].textContent.toLowerCase().includes(q); });
            update();
        });
        // 行のどこを押しても、チェックを入れ外しする
        rows.addEventListener('click', (event) => {
            const tr = event.target.closest('tr');
            if (!tr) {
                return;
            }
            if (!event.target.matches('input')) {
                const check = tr.querySelector('input');
                check.checked = !check.checked;
            }
            update();
        });
        // 「選択」：選んだものを、押せない入力欄に「 / 」でつないで出す（検索は「検索」を押したとき。何もチェックしていなければ指定なし。W）
        modal.querySelector('[data-pick-apply]').addEventListener('click', () => {
            if (field) {
                const checked = [...rows.querySelectorAll('input:checked')];
                field.querySelector('[data-pick-values]').innerHTML = checked.map((c) => '<input type="hidden" name="' + esc(field.dataset.listPick) + '[]" value="' + esc(c.value) + '">').join('');
                const view = field.querySelector('[data-pick-view]');
                view.value = checked.map((c) => c.closest('tr').cells[1].textContent).join(SEPARATOR);
                view.title = view.value;
            }
            window.BlogOS.closeModal(modal);
        });
        modal._open = (pickField) => {
            field = pickField;
            const options = JSON.parse(field.querySelector('[data-pick-options]').textContent);
            const now = [...field.querySelectorAll('[data-pick-values] input')].map((i) => i.value);
            modal.querySelector('.modal-title-text').textContent = field.dataset.pickTitle;
            filter.value = '';
            rows.innerHTML = options.map(([value, text]) => '<tr><td class="list-pick-check"><input type="checkbox" value="' + esc(value) + '"' + (now.includes(value) ? ' checked' : '') + ' aria-label="' + esc(text) + '"></td><td>' + esc(text) + '</td></tr>').join('');
            update();
            window.BlogOS.openModal(modal);
        };
    };

    // ------------------------------------------------------------------
    // 3. 一覧の表：高さは「見出し1行＋折り返しのない1行×15行」に固定し、超える分は表の中でスクロール（D-153-12・D-192-01）
    //    以前は、表の1〜15行目の実際の高さにしていたため、折り返しのある表（スマホの幅の、行ごとのカードの形を含む）ほど高くなっていた。
    //    1行の高さは、表と同じ class の見えない表（見出し1行・折り返しのない1行）を、その場に置いて測る（テーマ・画面の幅の違いも入る）。
    //    スマホの幅の、行ごとのカードの形（stacked。表ごとに、幅に収まらないときだけ）でも、ふつうの表の形で測る（どの表も同じ高さにするため）。
    //    行が少ない表は、行の分の高さのまま（上限の高さにする）
    //    表ではなく画像などを並べた一覧（data-list-scroll-grid。例：画像の一覧）も、一覧の表（data list-table）と同じ高さにする（D-218-02）
    // ------------------------------------------------------------------
    const fixedHeight = (scroll, className) => {
        const probe = document.createElement('table');
        probe.className = className;
        probe.classList.remove('stacked');
        probe.setAttribute('aria-hidden', 'true');
        probe.style.cssText = 'position:absolute; visibility:hidden; left:0; top:0; width:100%;';
        probe.innerHTML = '<thead><tr><th style="white-space:nowrap">あ</th></tr></thead><tbody><tr><td style="white-space:nowrap">あ</td></tr></tbody>';
        scroll.appendChild(probe);
        const head = probe.tHead.getBoundingClientRect().height;
        const row = probe.tBodies[0].rows[0].getBoundingClientRect().height;
        probe.remove();

        return Math.ceil(head + row * ROWS + 1);
    };
    const fitTables = () => document.querySelectorAll('[data-list-scroll]').forEach((scroll) => {
        scroll.style.maxHeight = '';
        const table = scroll.querySelector('table');
        const className = table ? table.className : (scroll.hasAttribute('data-list-scroll-grid') ? 'data list-table' : null);
        if (className !== null) {
            const height = fixedHeight(scroll, className);
            scroll.style.maxHeight = height + 'px';
            // 列が収まらず、表の中に横のスクロールバーが出るときは、その分だけ高くする（15行が隠れないように。D-223-05）
            const style = window.getComputedStyle(scroll);
            const bar = scroll.offsetHeight - scroll.clientHeight - parseFloat(style.borderTopWidth) - parseFloat(style.borderBottomWidth);
            if (bar > 0) {
                scroll.style.maxHeight = (height + bar) + 'px';
            }
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-list-settings]').forEach(setupSettings);
        document.querySelectorAll('[data-list-multi]').forEach(setupMulti);
        document.querySelectorAll('[data-list-pick-modal]').forEach(setupPick);
        document.querySelectorAll('[data-list-pick]').forEach((field) => {
            field.querySelector('[data-pick-open]').addEventListener('click', () => {
                const modal = document.getElementById(field.dataset.pickModal);
                if (modal && modal._open) {
                    modal._open(field);
                }
            });
        });
        document.querySelectorAll('[data-list-filter]').forEach((form) => form.addEventListener('submit', () => document.querySelectorAll('.list-multi[open]').forEach(closeMulti)));
        fitTables();
    });
    // スマホの表のカード・表の文字の区切り（public/js/blogos.js）は、読み込みの後に切り替わるため、高さを測り直す
    window.addEventListener('load', () => setTimeout(fitTables, 300));
    window.addEventListener('resize', fitTables);
    // 一覧のページ送りで、表を入れ替えたとき（public/js/blogos.js。D-215-01）
    document.addEventListener('blogos:list-replaced', fitTables);
})();
