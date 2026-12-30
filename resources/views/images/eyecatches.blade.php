{{--
    カテゴリごとのアイキャッチ（D-32-03）：技術（カテゴリ）ごとの共通の画像。子のカテゴリに設定がなければ、親の設定を使う

    条件パネル・一覧パネルの表は、表示項目の設定で決める（一覧パネルの設定（歯車）のアイコンのポップアップ。D-153。docs/BLOGOS_UI.md 3-9。D-186-01）。
    一覧の定義は App\Support\ListSettings\Definitions\EyecatchList（行：選択中のブログのカテゴリ。設定のないカテゴリも出す。並べ替えていないときは、カテゴリ一覧と同じ親子の順）。
    最初の設定は ID・親カテゴリ・名前・記事（記事の数）・アイキャッチ（今の設定）。「今の記事で多い画像」の列は、なくした（D-187-01）。ID から、カテゴリの詳細（/categories/{id}）を開く。
    一覧のパネルの題名の行の右端は、DB（BlogOS の DB のアイキャッチの設定の一覧。カテゴリの検索条件は引き継がない。D-186-01）→ 設定（歯車）。
    アイキャッチの設定には変更履歴のテーブルがないため、履歴パネルは出さない。
    行の右端の「編集」で、アイキャッチのポップアップ（編集のモード）を開き、画像を1つ選んで「更新」すると、そのカテゴリだけを保存する（表の下の「保存する」はなくした。D-186-02）。
    ポップアップの画像は全部（上限なし）を、画像の画面と同じく、全○件 → 画像の並び → ページ送り（1ページ50枚）で出す。
    先頭は「親のカテゴリの設定を使う」（ページ送りの外。全○件には数えない）、画像の並びの1つ目は、そのカテゴリの記事で多い画像（印を付ける）、その後は WordPress の番号の新しい順。
--}}

@extends('layouts.app')

@section('content')

    <h1>カテゴリごとのアイキャッチ</h1>

    <p>
        <a href="{{ route('images.index') }}">画像</a>
    </p>

    @include('partials.flash')

    <p class="text-muted">
        新しい記事には、記事のカテゴリ（なければ親のカテゴリ）のアイキャッチを設定します（記事の作成への組み込みは、HTMLのルールと一緒に行います）。
        選べるのは、WordPress のメディアにある画像です。新しい技術のカテゴリで画像が必要なときは、<a href="{{ route('images.index', ['kind' => 'eyecatch']) }}">画像</a>の画面でアイキャッチを作り（画像モデル、またはアップロード）、WordPress に登録してから、ここで選んでください。
        「編集」で開く画像の並びの「記事で多い」は、そのカテゴリの記事で、いちばん多く使われているアイキャッチです。
    </p>

    {{-- 条件パネル：検索可にした項目だけ（1つもなければ出さない。D-153-06） --}}
    @include('partials.list.filter-panel', ['list' => $list])

    @include('partials.list.list-panel', [
        'list'       => $list,
        'dbUrl'      => route('database.blogos-db.index', ['table' => 'category_eyecatches']),
        'dbTitle'    => 'カテゴリのアイキャッチ一覧',
        'dbCarry'    => false,
        'rowActions' => ['heading' => '操作', 'view' => 'images.partials.eyecatch-edit-button', 'with' => ['eyecatchUsed' => $eyecatchUsed]],
        // 行の「編集」で開くポップアップの値（下のスクリプトの rows）は、このページの行の分だけのため、ページ送りは画面ごと読み込み直す（D-215-01）
        'pageReload' => true,
    ])

    {{-- アイキャッチのポップアップ（編集のモード。行の「編集」で、そのカテゴリの値を入れて開く） --}}
    <div id="eyecatch-edit-modal" class="blog-switch-modal site-modal" data-modal-mode="{{ \App\Support\ModalMode::EDIT }}">
        <div class="blog-switch-dialog">
            @include('partials.modal-title', ['title' => 'アイキャッチ', 'tip' => "新しい記事に設定するアイキャッチです（WordPress には送りません。既存の記事のアイキャッチは変えません）。\n「親のカテゴリの設定を使う」にすると、このカテゴリの設定を外します。"])
            <form method="POST" action="{{ route('images.eyecatches.update') }}">
                @csrf
                @method('PUT')
                @include('partials.selected-blog-field')
                <input type="hidden" name="category_id" value="" data-eyecatch-category>
                <input type="hidden" name="media_id" value="" data-eyecatch-media>
                <p>カテゴリ：<strong data-eyecatch-category-name></strong></p>
                <div class="eyecatch-pick-scroll" data-eyecatch-scroll>
                    <div class="eyecatch-pick-grid" data-eyecatch-parent></div>
                    <p class="list-count" data-eyecatch-count></p>
                    <div class="eyecatch-pick-grid" data-eyecatch-grid></div>
                    <nav class="list-pager" role="navigation" aria-label="ページ送り" data-eyecatch-pager></nav>
                </div>
                <div class="blog-switch-actions">
                    @include('partials.modal-submit', ['mode' => \App\Support\ModalMode::EDIT, 'submitIcon' => \App\Support\ButtonIcon::BLOGOS])
                    <button type="button" class="btn-secondary" data-modal-close>キャンセル</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // アイキャッチのポップアップ：行の「編集」で、そのカテゴリの今の設定を選んだ状態で開く（D-186-02）。
        // 画像は全部を、全○件 → 画像の並び → ページ送り（1ページ50枚。ほかの一覧と同じ ListPage::PER_PAGE）で出す。
        // 選んだ画像は、ページを移っても覚えておき、「更新」で送る（隠した欄 media_id。空なら設定を外す）
        (function () {
            const media = @json($eyecatchMedia);
            const rows = @json((object) $eyecatchRows);
            const perPage = {{ \App\Support\ListPage::PER_PAGE }};
            const modal = document.getElementById('eyecatch-edit-modal');
            if (! modal) {
                return;
            }
            const byId = new Map(media.map((item) => [String(item.id), item]));
            const parentBox = modal.querySelector('[data-eyecatch-parent]');
            const grid = modal.querySelector('[data-eyecatch-grid]');
            const count = modal.querySelector('[data-eyecatch-count]');
            const pager = modal.querySelector('[data-eyecatch-pager]');
            const esc = (text) => String(text).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
            let state = { picked: '', ids: [], usedId: '', usedCount: '', page: 1 };

            const option = (value, thumb, name, badge) => '<label class="blog-switch-option' + (state.picked === value ? ' is-checked' : '') + '">'
                + '<span class="eyecatch-pick-head"><input type="radio" name="eyecatch_pick" value="' + value + '"' + (state.picked === value ? ' checked' : '') + '>' + badge + '</span>'
                + thumb + '<span class="eyecatch-pick-name">' + name + '</span></label>';
            const bind = () => modal.querySelectorAll('input[name="eyecatch_pick"]').forEach((radio) => radio.addEventListener('change', () => {
                state.picked = radio.value;
                modal.querySelector('[data-eyecatch-media]').value = radio.value;
                modal.querySelectorAll('.blog-switch-option').forEach((label) => label.classList.toggle('is-checked', label.contains(radio)));
            }));
            // ページ送り：ほかの一覧と同じ形（「全○件を表示」・「全○件中 a〜b件を表示」と、前へ・番号・次へ。partials/list/pager）
            const pages = (last) => {
                const shown = [];
                for (let i = 1; i <= last; i++) {
                    if (i === 1 || i === last || Math.abs(i - state.page) <= 2) {
                        shown.push(i);
                    } else if (shown[shown.length - 1] !== '...') {
                        shown.push('...');
                    }
                }
                return shown;
            };
            const render = () => {
                const total = state.ids.length;
                const last = Math.max(1, Math.ceil(total / perPage));
                state.page = Math.min(Math.max(1, state.page), last);
                const from = (state.page - 1) * perPage;
                const slice = state.ids.slice(from, from + perPage);
                count.textContent = '全' + total.toLocaleString() + '件';
                grid.innerHTML = slice.map((id) => {
                    const item = byId.get(id);
                    return option(id, '<img class="eyecatch-pick-thumb" src="' + esc(item.url) + '" alt="" loading="lazy">',
                        esc(item.name) + '<br><span class="text-muted">' + esc(item.size) + '</span>',
                        id === state.usedId ? '<span class="eyecatch-pick-badge">記事で多い（' + state.usedCount + '記事）</span>' : '');
                }).join('');
                const link = (page, text) => '<a href="#" data-eyecatch-page="' + page + '">' + text + '</a>';
                pager.innerHTML = '<p>' + (total > perPage ? '全' + total.toLocaleString() + '件中 ' + (from + 1) + '〜' + (from + slice.length) + '件を表示' : '全' + total.toLocaleString() + '件を表示') + '</p>'
                    + '<p class="list-pages">' + (state.page > 1 ? link(state.page - 1, '« 前へ') : '<span>« 前へ</span>')
                    + pages(last).map((page) => ' ' + (page === '...' ? '<span>...</span>' : page === state.page ? '<strong aria-current="page">' + page + '</strong>' : link(page, page))).join('')
                    + ' ' + (state.page < last ? link(state.page + 1, '次へ »') : '<span>次へ »</span>') + '</p>';
                pager.querySelectorAll('[data-eyecatch-page]').forEach((a) => a.addEventListener('click', (event) => {
                    event.preventDefault();
                    state.page = Number(a.dataset.eyecatchPage);
                    render();
                    modal.querySelector('[data-eyecatch-scroll]').scrollTop = 0;
                }));
                bind();
            };

            document.querySelectorAll('[data-eyecatch-edit]').forEach((button) => button.addEventListener('click', () => {
                const categoryId = button.dataset.eyecatchEdit;
                const row = rows[categoryId];
                if (! row) {
                    return;
                }
                const usedId = button.dataset.used && byId.has(button.dataset.used) ? button.dataset.used : '';
                state = { picked: row.saved !== null && byId.has(String(row.saved)) ? String(row.saved) : '', ids: [...byId.keys()], usedId: usedId, usedCount: button.dataset.usedCount || '', page: 1 };
                // このカテゴリの記事で多い画像を先頭に、残りは WordPress の番号の新しい順
                if (usedId) {
                    state.ids.splice(state.ids.indexOf(usedId), 1);
                    state.ids.unshift(usedId);
                }
                // 今の設定の画像があるページを開く
                if (state.picked !== '') {
                    state.page = Math.floor(state.ids.indexOf(state.picked) / perPage) + 1;
                }
                modal.querySelector('[data-eyecatch-category]').value = categoryId;
                modal.querySelector('[data-eyecatch-media]').value = state.picked;
                modal.querySelector('[data-eyecatch-category-name]').textContent = row.name;
                // 「親のカテゴリの設定を使う」（設定を外す）は、ページ送りの外で、いつも先頭に出す
                parentBox.innerHTML = option('', row.parent ? '<img class="eyecatch-pick-thumb is-parent" src="' + esc(row.parent.url) + '" alt="">' : '<span class="eyecatch-pick-thumb">画像なし</span>',
                    '親のカテゴリの設定を使う<br><span class="text-muted">' + (row.parent ? '（「' + esc(row.parent.from) + '」の画像）' : (row.hasParent ? '（親にも設定がないため、付きません）' : '（親のカテゴリがないため、付きません）')) + '</span>', '');
                render();
                modal.querySelector('[data-eyecatch-scroll]').scrollTop = 0;
            }));
        })();
    </script>

@endsection
