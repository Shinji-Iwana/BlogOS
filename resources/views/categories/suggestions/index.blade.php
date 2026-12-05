{{--
    子カテゴリ案一覧（D-149-02・D-154-03）。URL は /categories/suggestions（カテゴリの管理の /categories の下）。カテゴリ一覧の上のリンクから開く。

    一覧の共通ルール：条件パネル＋一覧パネル。表は表示項目の設定で決める（D-153。docs/BLOGOS_UI.md 3-9。一覧の定義は App\Support\ListSettings\Definitions\CategorySuggestionList）。
    案の表（topic_suggestions）には変更履歴のテーブルがないため、変更履歴パネルは出ない。
    最初は、状態が確認待ちの案だけ（状態の条件。条件パネルの状態の欄を選んだ状態にする。D-153-16）。
    並べ替えていないときは、親カテゴリはカテゴリ一覧と同じ順、その中は優先度（高・中・低）の順。
    ID から子カテゴリ案詳細（categories.suggestions.show）を開く。「登録」「見送り」は詳細の画面に置き、一覧には出さない（D-154-03）。
    一覧パネルの題名の行の AI（OpenAI）のアイコン（ツールチップ「企画」）から、AI のモードのポップアップ（partials/ai-modal）を開いて、AI に子カテゴリの案を出させる（D-150-02）。
--}}

@extends('layouts.app')

@section('content')

    <h1>子カテゴリ案一覧</h1>

    <p><a href="{{ route('categories.index') }}">カテゴリ一覧へ</a></p>

    @php
        $planningFailed = old('_form') === 'category-planning' && $errors->any();
    @endphp
    {{-- 「企画」のポップアップの誤りは、ポップアップの中に出す（D-128-03 と同じ） --}}
    @unless ($planningFailed)
        @include('partials.flash')
    @endunless

    {{-- 条件パネル：検索可にした項目だけ（1つもなければ出さない。D-153-06） --}}
    @include('partials.list.filter-panel', ['list' => $list])

    @include('partials.list.list-panel', [
        'list'    => $list,
        'dbUrl'   => route('database.blogos-db.index', ['table' => 'topic_suggestions']),
        'dbTitle' => '記事の題材の提案一覧',
        'aiModal' => 'category-planning-modal',
        'aiTitle' => '企画',
    ])

    {{-- 「企画」のポップアップ（AI のモード）。ironman のパネルの切り抜きに閉じ込められないよう、パネルの外に置く --}}
    @include('partials.ai-modal', [
        'id'         => 'category-planning-modal',
        'title'      => '子カテゴリの企画',
        'action'     => route('topics.store'),
        'formName'   => 'category-planning',
        'fields'     => 'categories.suggestions.partials.planning-fields',
        'fieldsData' => ['planningParents' => $planningParents],
        'api'        => $api,
        'method'     => $method,
        'webSearch'  => true,
        'note'       => 'Web検索ありの API 実行で、1回あたり約 $0.05 です。',
    ])

@endsection
