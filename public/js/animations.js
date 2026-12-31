/**
 * 画面「アニメーション」（resources/views/animations/index。D-198）
 *
 * ironman テーマのアニメーションの設定を、このブラウザの localStorage（blogos.animations）に読み書きし、一覧と編集のポップアップに出す。
 * 保存する形は、以前（「画面のテーマ」のポップアップ）と同じ：{名前}: on／off（アークリアクターは always／when／off と reactor-{条件}）。
 * 種類は {名前}-type。反映は themes/ironman/js/script.js（ほかのタブ・右パネルの外の画面には、ブラウザの storage の知らせで伝わる）。
 * 項目・種類・初めの値は、画面の中の JSON（App\Support\Animations）。
 */
(() => {
    'use strict';

    const source = document.getElementById('animation-data');
    if (!source) {
        return;
    }
    const STORAGE = 'blogos.animations';
    const { defaults, scopes, loads, items } = JSON.parse(source.textContent);
    const keys = Object.keys(items);

    // 読む：{ 名前: { on, type, when } }
    const read = () => {
        let saved = {};
        try {
            saved = JSON.parse(window.localStorage.getItem(STORAGE) || '{}') || {};
        } catch (e) {
            saved = {};
        }

        return Object.fromEntries(keys.map((key) => {
            const item = items[key];
            const raw = saved[key] || defaults[key];
            const value = { on: raw !== 'off', type: saved[`${key}-type`] };
            // アークリアクターは、動かしている間は、値そのものが種類（always・when）。止めている間は、選んでいた種類を -type に残す
            if (key === 'reactor' && value.on) {
                value.type = raw;
            }
            if (item.types && !Object.hasOwn(item.types, value.type)) {
                value.type = item.type;
            }
            if (item.when) {
                value.when = Object.keys(item.when).filter((when) => saved[`${key}-${when}`] !== 'off');
            }

            return [key, value];
        }));
    };

    const write = (all) => {
        const save = {};
        keys.forEach((key) => {
            const item = items[key];
            const value = all[key];
            save[key] = value.on ? (key === 'reactor' ? value.type : 'on') : 'off';
            if (item.types) {
                save[`${key}-type`] = value.type;
            }
            Object.keys(item.when || {}).forEach((when) => {
                save[`${key}-${when}`] = value.when.includes(when) ? 'on' : 'off';
            });
        });
        try {
            window.localStorage.setItem(STORAGE, JSON.stringify(save));
        } catch (e) {
            return false;
        }
        // 保存した画面には storage の知らせが来ないため、同じ知らせを出す（この画面でもすぐに切り替わるように）
        window.dispatchEvent(new StorageEvent('storage', { key: STORAGE }));

        return true;
    };

    const typeText = (key, all) => {
        const item = items[key];
        const value = all[key];
        if (!item.types) {
            return '-';
        }
        if (item.when && value.type === 'when') {
            return `${item.types.when}（${value.when.map((when) => item.when[when]).join('・') || 'なし'}）`;
        }
        if (value.type === 'sync') {
            return `${item.types.sync}（${all.drawer.on ? items.drawer.types[all.drawer.type] : '無効'}）`;
        }

        return item.types[value.type];
    };

    // ---- 一覧 ----
    const body = document.getElementById('animation-rows');
    const rows = Array.from(body.children);
    const sort = { by: null, direction: 1 };

    const sortRows = () => {
        const all = read();
        const value = {
            label: (key) => items[key].label,
            scope: (key) => scopes.indexOf(items[key].scope),
            enabled: (key) => (all[key].on ? 1 : 0),
            load: (key) => loads.indexOf(items[key].load),
        }[sort.by];
        const list = rows.map((row, index) => ({ row, index, value: value ? value(row.dataset.key) : 0 }));
        list.sort((a, b) => (typeof a.value === 'string' ? a.value.localeCompare(b.value, 'ja') : a.value - b.value) * sort.direction || a.index - b.index);
        body.append(...list.map((entry) => entry.row));
        document.querySelectorAll('[data-animation-sort]').forEach((link) => {
            link.querySelector('.list-sort-icon')?.remove();
            if (link.dataset.animationSort === sort.by) {
                const icon = document.createElement('span');
                icon.className = 'list-sort-icon';
                icon.setAttribute('aria-label', sort.direction > 0 ? '昇順' : '降順');
                icon.textContent = sort.direction > 0 ? '↑' : '↓';
                link.append(icon);
            }
        });
    };

    const render = () => {
        const all = read();
        rows.forEach((row) => {
            const key = row.dataset.key;
            // 有効 / 無効：トグルボタンの形（partials/toggle-state。D-219-01）の向きと、見えない文字を変える
            const enabledCell = row.querySelector('[data-cell="enabled"]');
            enabledCell.querySelector('.toggle-track').classList.toggle('is-on', all[key].on);
            enabledCell.querySelector('[data-toggle-word]').textContent = all[key].on ? '有効' : '無効';
            row.querySelector('[data-cell="type"]').textContent = typeText(key, all);
            row.querySelectorAll('[data-dim]').forEach((cell) => cell.classList.toggle('schedule-row-disabled', !all[key].on));
        });
        sortRows();
    };

    // 見出しを押すと、昇順 → 降順 → 解除
    document.querySelectorAll('[data-animation-sort]').forEach((link) => link.addEventListener('click', (event) => {
        event.preventDefault();
        if (sort.by !== link.dataset.animationSort) {
            sort.by = link.dataset.animationSort;
            sort.direction = 1;
        } else if (sort.direction > 0) {
            sort.direction = -1;
        } else {
            sort.by = null;
            sort.direction = 1;
        }
        sortRows();
    }));

    // 保存して、ポップアップを閉じ、結果を出す
    const save = (form, all, text) => {
        const saved = write(all);
        window.BlogOS.closeModal(form.closest('.site-modal'));
        render();
        const flash = document.getElementById('animation-flash');
        flash.textContent = saved ? text : 'このブラウザに保存できないため、変更できませんでした。';
        flash.className = saved ? 'text-ok' : 'text-error';
        flash.hidden = false;
        window.scrollTo({ top: 0 });
    };

    // ---- 編集のポップアップ ----
    document.querySelectorAll('[data-animation-form]').forEach((form) => {
        const key = form.dataset.animationForm;
        const item = items[key];
        const enabled = form.querySelector('[name="enabled"]');
        const types = form.querySelector('[data-animation-types]');
        const when = form.querySelector('[data-animation-when]');
        const typeValue = () => form.querySelector('[name="type"]:checked')?.value;
        // 有効を外している間は、種類を選べない。条件は「次のときだけ動かす」のときだけ選べる
        const toggle = (area, active) => {
            area.classList.toggle('is-disabled', !active);
            area.querySelectorAll('input').forEach((input) => { input.disabled = !active; });
        };
        const refresh = () => {
            if (types) {
                toggle(types, enabled.checked);
            }
            if (when) {
                toggle(when, enabled.checked && typeValue() === 'when');
            }
        };
        form.addEventListener('change', refresh);

        // 開くたびに、保存した値に戻す（キャンセルで閉じた変更を残さない）
        document.querySelector(`[data-modal-open="${form.closest('.site-modal').id}"]`).addEventListener('click', () => {
            const value = read()[key];
            enabled.checked = value.on;
            form.querySelectorAll('[name="type"]').forEach((radio) => { radio.checked = radio.value === value.type; });
            form.querySelectorAll('[name="when"]').forEach((check) => { check.checked = value.when.includes(check.value); });
            refresh();
        });

        form.addEventListener('submit', (event) => {
            event.preventDefault();
            const all = read();
            all[key].on = enabled.checked;
            if (item.types) {
                all[key].type = typeValue();
            }
            if (item.when) {
                all[key].when = Array.from(form.querySelectorAll('[name="when"]:checked')).map((check) => check.value);
            }
            save(form, all, `「${item.label}」を更新しました。`);
        });
    });

    // ---- 全て動かす・全て止める ----
    document.querySelectorAll('[data-animation-all]').forEach((form) => form.addEventListener('submit', (event) => {
        event.preventDefault();
        const on = form.dataset.animationAll === 'on';
        const all = read();
        keys.forEach((key) => { all[key].on = on; });
        // 以前の「全て動かす」「全て止める」と同じく、アークリアクターの条件は、全て選んだ形に戻す
        if (on) {
            all.reactor.type = 'always';
        }
        all.reactor.when = Object.keys(items.reactor.when);
        save(form, all, on ? 'アニメーションを、全て有効にしました。' : 'アニメーションを、全て無効にしました。');
    }));

    // ほかのタブで変えたとき
    window.addEventListener('storage', (event) => {
        if (event.key === STORAGE) {
            render();
        }
    });
    render();
})();
