{{--
    記事の企画（D-40）

    記事の案だけを扱う（D-155-03）。足りない子カテゴリの案（単位「親カテゴリの、足りない子カテゴリ」）は、子カテゴリ案一覧・カテゴリ一覧の「企画」に切り出したため、
    この画面では、単位の選択・子カテゴリの案の行は出さない（送る単位は、いつも「子カテゴリの、まだ記事にしていない内容」）。
    カテゴリの選ぶ欄は、子カテゴリ（親カテゴリの名前ごとにまとめる）と、子カテゴリのないカテゴリだけ。
    確認待ちの表は、記事の案だけ（子カテゴリの案に付いている最初の記事の案は出さない）。

    上から：条件パネル＋一覧パネル（記事の案。子カテゴリの案に付いている最初の記事の案も出す。最初は確認待ちだけ。一覧の定義は TopicSuggestionList。D-156-01）
    → 確認待ちの記事の案・採用した記事の案（「採用」「見送り」・「この案で新規記事を作る」の置き場所。扱いは、あとで決める）→ カテゴリごとの記事種類 → AIを使わない手がかり。
    一覧パネルの題名の行のアイコンは、AI（企画）→ DB → 設定。DB は、種類が記事の案の DB確認の一覧を開く（D-156-03）。
    AI に案を出させるのは、「企画」のアイコンから開く AI のモードのポップアップ（partials/ai-modal。子カテゴリの企画と同じ形で、項目は topics/partials/planning-fields。D-156-02）。
    「このカテゴリを企画する」（category_id）から開いたときは、そのカテゴリを選んでポップアップを開く。
--}}

@extends('layouts.app')

@section('content')

    <h1>記事の企画</h1>

    <p><a href="{{ route('categories.suggestions.index') }}">子カテゴリ案一覧</a> / <a href="{{ route('launches.index') }}">カテゴリの立ち上げ</a> / <a href="{{ route('drafts.index') }}">編集案一覧</a></p>

    @php
        $planningFailed = old('_form') === 'topic-planning' && $errors->any();
    @endphp
    {{-- 「企画」のポップアップの誤りは、ポップアップの中に出す（D-128-03 と同じ） --}}
    @unless ($planningFailed)
        @include('partials.flash')
    @endunless
    @include('partials.ai-credit-notice')

    {{-- 記事の案の一覧（一覧の共通ルール。条件パネルは検索可にした項目だけ。D-156-01） --}}
    @include('partials.list.filter-panel', ['list' => $list])

    @include('partials.list.list-panel', [
        'list'    => $list,
        'dbUrl'   => route('database.blogos-db.index', ['table' => 'topic_suggestions']),
        'dbTitle' => '記事の題材の提案一覧',
        'aiModal' => 'topic-planning-modal',
        'aiTitle' => '企画',
    ])

    {{-- 「企画」のポップアップ（AI のモード。子カテゴリの企画と同じ形。D-156-02）。ironman のパネルの切り抜きに閉じ込められないよう、パネルの外に置く --}}
    @include('partials.ai-modal', [
        'id'         => 'topic-planning-modal',
        'title'      => '記事の企画',
        'action'     => route('topics.store'),
        'formName'   => 'topic-planning',
        'fields'     => 'topics.partials.planning-fields',
        'fieldsData' => ['categories' => $categories, 'counts' => $counts, 'selected' => $selected, 'kinds' => $kinds],
        'api'        => $api,
        'method'     => $method,
        'webSearch'  => true,
        'note'       => 'Web検索ありの API 実行で、1回あたり約 $0.05 です。結果は「確認待ちの記事の案」に届きます。',
        'autoOpen'   => $selected !== 0,
    ])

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
