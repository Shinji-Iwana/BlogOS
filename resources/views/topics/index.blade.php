{{--
    記事の企画（D-40）

    記事の案だけを扱う（D-155-03）。足りない子カテゴリの案（単位「親カテゴリの、足りない子カテゴリ」）は、子カテゴリ案一覧・カテゴリ一覧の「企画」に切り出したため、
    この画面では、単位の選択・子カテゴリの案の行は出さない（送る単位は、いつも「子カテゴリの、まだ記事にしていない内容」）。
    カテゴリの選ぶ欄は、子カテゴリ（親カテゴリの名前ごとにまとめる）と、子カテゴリのないカテゴリだけ。
    確認待ちの表は、記事の案だけ（子カテゴリの案に付いている最初の記事の案は出さない）。
--}}

@extends('layouts.app')

@section('content')

    <h1>記事の企画</h1>

    <p><a href="{{ route('categories.suggestions.index') }}">子カテゴリ案一覧</a> / <a href="{{ route('launches.index') }}">カテゴリの立ち上げ</a> / <a href="{{ route('drafts.index') }}">編集案一覧</a></p>

    @include('partials.flash')
    @include('partials.ai-credit-notice')

    <fieldset style="max-width:900px;">
        <legend>AIで企画する</legend>
        <form method="POST" action="{{ route('topics.store') }}">
            @csrf
            @include('partials.selected-blog-field')
            {{-- 単位は、いつも記事の案（足りない子カテゴリの案は、子カテゴリ案一覧・カテゴリ一覧の「企画」から。D-155-03） --}}
            <input type="hidden" name="unit" value="articles">
            <p>
                <label>カテゴリ
                    {{-- 子カテゴリを、親カテゴリの名前ごとにまとめる。子カテゴリのないカテゴリは、そのまま選べる --}}
                    <select name="category_id">
                        @foreach ($categories->whereNull('parent_id') as $parent)
                            @php $children = $categories->where('parent_id', $parent->id); @endphp
                            @if ($children->isEmpty())
                                <option value="{{ $parent->id }}" @selected($selected === $parent->id)>{{ $parent->name }}（{{ $counts[$parent->id] ?? 0 }}記事）</option>
                            @else
                                <optgroup label="{{ $parent->name }}">
                                    @foreach ($children as $child)
                                        <option value="{{ $child->id }}" @selected($selected === $child->id)>{{ $child->name }}（{{ $counts[$child->id] ?? 0 }}記事）</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        @endforeach
                    </select>
                </label>
            </p>
            <p class="text-muted">選んだカテゴリの、まだ記事にしていない内容の案を出します（子カテゴリを選びます。子カテゴリのないカテゴリは、そのまま選べます）。</p>
            {{-- 記事種類の指定（少ない種類を狙う・収益記事を企画する。D-83-04） --}}
            <p>
                <label>記事種類の指定
                    <select name="article_kind">
                        <option value="">指定なし（AI が選ぶ）</option>
                        @foreach ($kinds as $value => $label)
                            <option value="{{ $value }}" @selected(old('article_kind') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                @include('partials.tip', ['tip' => "指定すると、その記事種類の案だけを出します。下の「カテゴリごとの記事種類」で少ない種類を選ぶと、偏りを減らせます。\n収益記事は、登録済みの教材（提携中のリンクがあり、情報を調べたもの）から比べる教材を選び、収益記事へのリンクを置く集客記事も案に含めます。ブログ全体で、1つのテーマにつき1記事にします。"])
            </p>
            <p><label>補足（重点を置きたい内容・対象の読者など）<br><textarea name="notes" rows="2" style="width:100%;">{{ old('notes') }}</textarea></label></p>
            @include('materials.partials.method', ['method' => config('blogos.ai.methods.topic_planning', 'api'), 'webSearch' => true, 'prefix' => 'topic'])
            <p class="text-muted">Web検索ありの API 実行で、1回あたり約 $0.05 です。結果は下の「確認待ちの記事の案」に届きます。</p>
            <p><button type="submit">@include('partials.button-icon', ['to' => 'blogos'])企画する</button></p>
        </form>
    </fieldset>

    <section class="panel">
    <h2>確認待ちの記事の案（{{ $pending->count() }}件）</h2>
    @if ($pending->isEmpty())
        <p>ありません。</p>
    @else
        @php $pendingPage = \App\Support\ListPage::of($pending, 'pending_page')->fragment('pending'); @endphp
        <a id="pending"></a>
        @include('partials.history-count', ['paginator' => $pendingPage, 'order' => '作った順'])
        <div style="overflow-x:auto;">
            <table class="data">
                <thead><tr><th>カテゴリ</th><th>記事の案</th><th>優先度</th><th>理由・重複</th><th></th></tr></thead>
                <tbody>
                    @foreach ($pendingPage as $suggestion)
                        @include('topics.partials.row', ['suggestion' => $suggestion])
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $pendingPage->links() }}
    @endif
    </section>

    <section class="panel">
    <h2>採用した記事の案（最近の30件）</h2>
    @if ($accepted->isEmpty())
        <p>ありません。</p>
    @else
        <ul>
            @foreach ($accepted as $suggestion)
                <li>
                    {{ $suggestion->category?->name }}：{{ $suggestion->title }}
                    / <a href="{{ route('ai.generations.create', \App\Support\TopicLinks::newArticle($suggestion)) }}">この案で新規記事を作る</a>
                </li>
            @endforeach
        </ul>
    @endif
    </section>

    @include('topics.partials.type-matrix', ['matrix' => $matrix])

    <section class="panel">
    <h2>AIを使わない手がかり</h2>
    <h3>記事の少ないカテゴリ（2件以下）</h3>
    <p class="text-muted">記事が1〜2件だけのカテゴリは、評価が低くなりやすいため、記事を増やすか、まとめて公開する計画を立ててください。</p>
    <ul>
        @foreach ($thin as $category)
            <li>{{ $categories->firstWhere('id', $category->parent_id)?->name ? $categories->firstWhere('id', $category->parent_id)->name . ' ＞ ' : '' }}{{ $category->name }}：{{ $counts[$category->id] ?? 0 }}記事
                / <a href="{{ route('topics.index', ['category_id' => $category->id]) }}">このカテゴリを企画する</a></li>
        @endforeach
    </ul>

    <h3>記事が合っていない検索語句（直近90日・平均掲載順位が20位より下）</h3>
    @if ($queries->isEmpty())
        <p>ありません。</p>
    @else
        @php $queryPage = \App\Support\ListPage::of($queries, 'query_page')->fragment('queries'); @endphp
        <a id="queries"></a>
        @include('partials.history-count', ['paginator' => $queryPage, 'order' => '表示回数の多い順'])
        <table class="data">
            <thead><tr><th>検索語句</th><th>表示回数</th><th>クリック</th><th>平均順位</th><th>表示された記事</th></tr></thead>
            <tbody>
                @foreach ($queryPage as $query)
                    <tr><td>{{ $query->query }}</td><td>{{ $query->impressions }}</td><td>{{ $query->clicks }}</td><td>{{ number_format((float) $query->position, 1) }}</td><td>{{ $query->title }}</td></tr>
                @endforeach
            </tbody>
        </table>
        {{ $queryPage->links() }}
    @endif
    </section>

@endsection
