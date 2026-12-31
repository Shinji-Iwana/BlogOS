{{--
    収益用の教材（書籍・Udemy・スクール）の一覧（D-30）

    絞り込みは、ほかの一覧の画面と同じ「条件」パネル（種類・カテゴリ。「検索」で送る）にまとめ、
    「一覧」パネルの一番上に「検索条件」を出す（D-171-02。以前は種類のリンクと、選ぶとすぐ送るカテゴリの欄だった）。
    一覧パネルは、共通の一覧パネル（partials/list/list-panel）と同じ並び：検索条件 → 全○件 → 表 → 「全○件を表示」とページ送り。
    表の左端のチェック（AIでまとめて調べる）があるため、表示項目の設定（歯車）と DB のアイコンは置かない（アクティビティログと同じ形。D-166-03）
    一覧パネルの題名の行には、AI（OpenAI）のアイコン「企画」を置き、教材の企画のポップアップ（AI で新しい教材の候補を探す）を開く（D-172-02）
--}}

@extends('layouts.app')

@section('content')

    <h1>教材一覧</h1>

    <p>
        {{-- 教材を登録する画面（種類は書籍を選んだ状態で開く。登録の画面で選び直せる。D-171-01） --}}
        <a href="{{ route('materials.create') }}">教材を登録する</a>
        / <a href="{{ route('materials.programs.index') }}">アフィリエイト提携先一覧</a>
        / <a href="{{ route('materials.detected') }}">既存の記事のリンクから登録する</a>
        / <a href="{{ route('materials.suggestions.index') }}">教材案一覧</a>（{{ $pendingSuggestions }}件）
        / <a href="{{ route('materials.reviews.index') }}">記事の教材の見直し</a>
    </p>

    @php
        $discoveryFailed = old('_form') === 'material-discovery' && $errors->any();
    @endphp
    {{-- 「企画」のポップアップの誤りは、ポップアップの中に出す（D-128-03 と同じ） --}}
    @unless ($discoveryFailed)
        @include('partials.flash')
    @endunless

    @include('partials.ai-credit-notice')

    <p class="text-muted">
        記事の本文にある教材のリンクは、同期のたびに照合し、どの記事でどの教材を使っているかを記録します。
        記事に合う教材を選ぶための情報（分野・レベル・向いている場面など）は、各教材の「AIで調べる」で調べ、人が確認して登録します。
    </p>

    {{-- カテゴリごとのそろい具合（D-45） --}}
    @php $kinds = \App\Enums\MaterialKind::cases(); @endphp
    @php $coveragePage = \App\Support\ListPage::of($categories->filter(fn ($row) => isset($coverage[$row->id]))->values(), 'coverage_page')->fragment('coverage'); @endphp
    <details id="coverage" @if (! $category || request()->filled('coverage_page')) open @endif>
        <summary><strong>カテゴリごとの、記事で紹介に使える教材の数</strong></summary>
        <p class="text-muted" style="margin:4px 0;">
            記事の改修・新規記事作成では、記事のカテゴリと親カテゴリに登録した教材のうち、情報を調べてあり、提携中のリンクがある教材が候補になります。
            数は「このカテゴリに登録（＋親カテゴリに登録）」。記事があるのに0件の種類は赤字です（すべての種類が必要なわけではありません）。<br>
            「基礎の教材」は、向いている場面が「基礎から体系的に学びたい」の教材の数（親カテゴリの分を含む）です。集客記事は教材を必ず1件紹介し、記事に合う教材がなければ基礎の教材から選びます（D-91）。記事があるのに0件のカテゴリ（赤字）は、基礎の書籍を登録してください。
        </p>
        @include('partials.list.count', ['total' => $coveragePage->total()])
        <div class="list-table-scroll" data-list-scroll>
        <table class="data data-compact list-table" style="width:100%; font-size:90%;">
            <thead><tr><th>カテゴリ</th><th>記事</th><th>基礎の教材</th>@foreach ($kinds as $option)<th>{{ $option->label() }}</th>@endforeach<th>使えない教材</th></tr></thead>
            <tbody>
                @foreach ($coveragePage as $row)
                    @php $c = $coverage[$row->id]; @endphp
                    <tr @if ($category?->id === $row->id) class="row-current" @endif>
                        <td style="padding-left:{{ 4 + ($row->depth ?? 0) * 16 }}px;"><a href="{{ route('materials.index', ['category' => $row->id]) }}">{{ $row->name }}</a></td>
                        <td>{{ $c['posts'] }}</td>
                        <td @if ($c['posts'] > 0 && $c['basic'] === 0) class="text-error" @endif>{{ $c['basic'] }}</td>
                        @foreach ($kinds as $option)
                            @php $own = $c['own'][$option->value]; $inherited = $c['inherited'][$option->value]; @endphp
                            <td @if ($c['posts'] > 0 && $own + $inherited === 0) class="text-error" @endif>{{ $own }}@if ($inherited > 0)（+{{ $inherited }}）@endif</td>
                        @endforeach
                        <td @if ($c['unusable'] > 0) class="text-warn" @endif>{{ $c['unusable'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
        {{ $coveragePage->links('partials.list.pager') }}
    </details>

    @if ($category)
        @php $c = $coverage[$category->id]; @endphp
        <div class="bordered" style="padding:8px 12px; margin:12px 0;">
            <strong>カテゴリ「{{ $category->name }}」</strong>（公開中の記事 {{ $c['posts'] }}件）：
            @foreach ($kinds as $option)
                {{ $option->label() }} {{ $c['own'][$option->value] + $c['inherited'][$option->value] }}件{{ $loop->last ? '' : ' / ' }}
            @endforeach
            @if ($c['unusable'] > 0) / <span class="text-warn">使えない教材 {{ $c['unusable'] }}件</span>@endif
            <br>
            {{-- 一覧パネルの「企画」のアイコンと同じポップアップを、このカテゴリを選んで開く（D-172-02） --}}
            足りないとき：<a href="#" data-modal-open="material-discovery-modal">このカテゴリで、AIで新しい教材の候補を探す</a>（一覧パネルの「企画」のアイコンと同じ）
            / 情報を調べていない教材は、下の一覧でチェックして（初めから調べていない教材にチェックが入っています）「チェックした教材を調べる」
            / カテゴリの付け直しは、教材の名前から編集
        </div>
    @endif

    {{-- 条件（共通の条件パネル partials/list/filter-panel と同じ見た目。D-171-02） --}}
    <section class="panel list-filter-panel" id="materials-filter">
        @include('partials.panel-title', ['title' => '条件'])
        <form method="GET" action="{{ route('materials.index') }}">
            <div class="list-filter-grid">
                <div class="list-filter-field">
                    <label>
                        <span class="list-filter-label">種類</span>
                        <select name="kind">
                            <option value="">（指定なし）</option>
                            @foreach (\App\Enums\MaterialKind::cases() as $option)
                                <option value="{{ $option->value }}" @selected($kind === $option)>{{ $option->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div class="list-filter-field">
                    <label>
                        <span class="list-filter-label">カテゴリ @include('partials.tip', ['tip' => '親カテゴリに登録した教材も出します（記事で候補になる範囲と同じです）。'])</span>
                        <select name="category">
                            <option value="">（指定なし）</option>
                            @foreach ($categories as $option)
                                <option value="{{ $option->id }}" @selected($category?->id === $option->id)>{{ str_repeat('　', $option->depth ?? 0) }}{{ $option->name }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </div>
            <div class="list-filter-actions"><button type="submit" class="btn-secondary">検索</button></div>
        </form>
    </section>

    <form method="POST" action="{{ route('materials.relink') }}" style="margin-bottom:8px;">
        @csrf
        @include('partials.selected-blog-field')
        <button class="btn-secondary" type="submit">@include('partials.button-icon', ['to' => 'blogos'])記事との照合をやり直す</button>
        <span class="text-muted">（教材を登録・更新したときは自動で行います）</span>
    </form>

        <form method="POST" action="{{ route('materials.research.many') }}" onsubmit="return confirm('チェックした教材を、AIでまとめて調べますか？（API実行・料金がかかります）');">
            @csrf
            @include('partials.selected-blog-field')

            {{-- 一覧（共通の一覧パネル partials/list/list-panel と同じ見た目。並びは種類・名前の順。D-171-02） --}}
            <section class="panel list-panel" id="materials-panel">
            {{-- 題名の行の AI（OpenAI）のアイコン「企画」：教材の企画のポップアップ（教材案一覧と共通。D-172-02） --}}
            @include('partials.panel-title', ['title' => '一覧', 'aiModal' => 'material-discovery-modal', 'aiTitle' => '企画'])
            {{-- 検索条件：指定した項目だけを出す（指定なしの項目は出さない。どれも指定なしなら出さない。D-194-06） --}}
            @php $materialConditions = array_filter(['種類' => $kind?->label(), 'カテゴリ' => $category ? $category->name . '（親カテゴリに登録した教材も出す）' : null]); @endphp
            @if ($materialConditions !== [])
                <p class="list-conditions-title">検索条件</p>
                <table class="data detail-table list-conditions">
                    @foreach ($materialConditions as $conditionName => $conditionValue)
                        <tr><th>{{ $conditionName }}</th><td>{{ $conditionValue }}</td></tr>
                    @endforeach
                </table>
            @endif
            @include('partials.list.count', ['total' => $materials->total()])
            <div class="list-table-scroll" data-list-scroll>
                <table class="data list-table">
                    <thead>
                        <tr>
                            <th><input type="checkbox" onclick="document.querySelectorAll('.material-check').forEach(c => c.checked = this.checked)"></th>
                            <th>名前</th><th>種類</th><th>版・出版日</th><th>カテゴリ・分野の語句</th><th>レベル・向いている場面</th><th>状態</th><th>記事で紹介に使えるか</th><th>使っている記事</th><th title="GA4 の離脱クリックのうち、この教材のリンクと決められたもの（購入された数ではありません）">リンクのクリック（28日・90日）</th><th>AIで調べた日</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($materials as $material)
                            <tr>
                                <td><input type="checkbox" class="material-check" name="selected[]" value="{{ $material->id }}" @checked($material->researched_at === null)></td>
                                <td>
                                    <a href="{{ route('materials.edit', ['id' => $material->id]) }}">{{ $material->name }}</a>
                                    @if ($material->successors->isNotEmpty())<br><span class="text-warn">新しい版：{{ $material->successors->pluck('name')->implode('、') }}</span>@endif
                                    @if ($material->previous)<br><span class="text-muted">前の版：{{ $material->previous->name }}</span>@endif
                                    @if ($programProblems[$material->id] ?? [])<br><span class="text-error">提携中でないリンク：{{ implode(' / ', $programProblems[$material->id]) }}</span>@endif
                                </td>
                                <td style="white-space:nowrap;">{{ $material->kind->label() }}</td>
                                <td>{{ $material->edition }} {{ \App\Support\DisplayTime::date($material->published_on) }}</td>
                                <td style="max-width:260px;">
                                    {{ $material->categories->pluck('name')->implode('、') }}
                                    @if ($ancestorIds !== [] && $material->categories->pluck('id')->intersect($ancestorIds)->isNotEmpty() && ! $material->categories->contains('id', $category->id))
                                        <br><span class="text-muted">（親カテゴリに登録）</span>
                                    @endif
                                    @if ($material->topics)<br><span class="text-muted">{{ implode('、', $material->topics) }}</span>@endif
                                </td>
                                <td style="max-width:220px;">
                                    {{ implode('、', array_map(fn ($v) => \App\Models\Material::LEVELS[$v] ?? $v, (array) $material->levels)) }}
                                    @if ($material->scenes)<br><span class="text-muted">{{ implode('、', array_map(fn ($v) => \App\Models\Material::SCENES[$v] ?? $v, $material->scenes)) }}</span>@endif
                                </td>
                                <td style="white-space:nowrap;">@if ($material->isActive()){{ $material->status->label() }}@else<span class="text-error">{{ $material->status->label() }}</span>@endif</td>
                                <td style="max-width:220px;">
                                    @if (($usability[$material->id] ?? []) === [])
                                        使える
                                    @else
                                        <span class="text-error">使えない：{{ implode(' / ', $usability[$material->id]) }}</span>
                                    @endif
                                    @if ($material->categories->isEmpty())<br><span class="text-warn">カテゴリが未登録（どの記事の候補にもなりにくい）</span>@endif
                                </td>
                                <td class="cell-num cell-nowrap">
                                    {{ $material->article_materials_count }}件
                                    @if ($needsReview[$material->id] ?? 0)<br><a href="{{ route('materials.reviews.index') }}" class="text-warn">見直し {{ $needsReview[$material->id] }}件</a>@endif
                                </td>
                                <td class="cell-num" style="white-space:nowrap;">{{ number_format($clicks28[$material->id] ?? 0) }} / {{ number_format($clicks90[$material->id] ?? 0) }}</td>
                                <td>{{ $material->researched_at ?\App\Support\DisplayTime::format($material->researched_at) : '未調査' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="11">{{ ($kind || $category) ? 'ありません。' : '教材はまだありません。まずは「既存の記事のリンクから登録する」から、記事で使っている教材を登録してください。' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $materials->links('partials.list.pager') }}
            </section>

            @unless ($materials->isEmpty())
            <section class="panel">
            <h2>チェックした教材を、AIでまとめて調べる</h2>
            @if ($api['configured'])
                <p class="text-muted">
                    API実行だけです（1つずつ調べるときは、教材の画面から手動実行も選べます）。結果は「教材案一覧」で確認して登録します。
                    @include('partials.ai-cost-line')。
                </p>
                @include('materials.partials.method', ['method' => 'api', 'webSearch' => true, 'prefix' => 'bulk', 'apiOnly' => true, 'api' => $api + ['defaults' => config('blogos.ai.api.defaults.material_research')]])
                <p><button type="submit">@include('partials.button-icon', ['to' => 'blogos'])チェックした教材を調べる</button></p>
            @else
                <p class="text-error">APIキーが設定されていないため、まとめて調べることはできません。教材の画面から、手動実行で1つずつ調べてください。</p>
            @endif
            </section>
            @endunless
        </form>

    {{-- 教材の「企画」のポップアップ（AI のモード）。カテゴリで絞り込んでいるときは、そのカテゴリを選んで開く。
         ironman のパネルの切り抜きと、チェックした教材を調べるフォームの外に置く（D-172-02） --}}
    @include('materials.partials.discovery-modal', ['discoverySelected' => $category?->id ?? 0])

    {{-- 15行を超える分を表の中でスクロールする動き（共通の一覧パネルと同じ。表示項目のポップアップがないため、ここで読み込む） --}}
    @once
        <script src="{{ asset('js/list-settings.js') }}?v={{ @filemtime(public_path('js/list-settings.js')) }}" defer></script>
    @endonce

@endsection
