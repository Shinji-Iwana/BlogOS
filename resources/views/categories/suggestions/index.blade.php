{{--
    子カテゴリ案（D-149-02）。URL は /categories/suggestions（カテゴリの管理の /categories の下）。カテゴリ一覧の上のリンクから開く。

    今は「確認待ちの子カテゴリの案」パネルだけ。記事の企画（AI。単位「親カテゴリの、足りない子カテゴリ」）が出した子カテゴリの案のうち、確認待ちのものを並べる。
    列は、親カテゴリ・子カテゴリの案（名前・スラッグ・範囲・位置）・優先度・理由・重複（同じ名前・スラッグのカテゴリがあるときの注意と、根拠の URL）・採用／見送り。
    並びは、親カテゴリはカテゴリ一覧と同じ順、その中は優先度（高・中・低）の順。一覧の共通ルール（パネル・表示件数の行・ページ送り。BLOGOS_UI 3-8）。
    採用・見送りは、記事の企画と同じ送り先（topics.review。BlogOS の中の案の状態だけを変え、WordPress は変えない）。
    案に付いている最初の記事の案（以前の AI の出力。D-149-01 で出さなくなった）は出さない。
    パネルの題名の行の右端の AI（OpenAI）のアイコン（ツールチップ「企画」）から、AI のモードのポップアップ（partials/ai-modal）を開いて、AI に子カテゴリの案を出させる（D-150-02）。
--}}

@extends('layouts.app')

@section('content')

    <h1>子カテゴリ案</h1>

    <p><a href="{{ route('categories.index') }}">カテゴリ一覧へ</a></p>

    @php $planningFailed = old('_form') === 'category-planning' && $errors->any(); @endphp
    {{-- 「企画」のポップアップの誤りは、ポップアップの中に出す（D-128-03 と同じ） --}}
    @unless ($planningFailed)
        @include('partials.flash')
    @endunless

    <section class="panel">
    @include('partials.panel-title', ['title' => '確認待ちの子カテゴリの案', 'aiModal' => 'category-planning-modal', 'aiTitle' => '企画'])
    @include('partials.history-count', ['paginator' => $pending, 'order' => '親カテゴリ・優先度の順'])
    <div style="overflow-x:auto;">
        <table class="data">
            <thead>
                <tr>
                    <th>親カテゴリ</th>
                    <th>子カテゴリの案</th>
                    <th class="cell-nowrap">優先度</th>
                    <th>理由・重複</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($pending as $suggestion)
                    <tr>
                        <td>@if ($suggestion->category)<a href="{{ route('categories.show', ['id' => $suggestion->category->id]) }}">{{ $suggestion->category->name }}</a>@endif</td>
                        <td style="max-width:460px;">
                            <strong>{{ $suggestion->title }}</strong>（{{ $suggestion->slug }}）
                            @if ($suggestion->scope)<br>{{ $suggestion->scope }}@endif
                            @if ($suggestion->roadmap_step)<br><span class="text-muted">位置：{{ $suggestion->roadmap_step }}</span>@endif
                        </td>
                        <td class="cell-nowrap">{{ \App\Models\TopicSuggestion::PRIORITIES[$suggestion->priority] ?? '-' }}</td>
                        <td style="max-width:320px;">
                            {{ $suggestion->reason }}
                            @if ($suggestion->duplicate_note)<br><span class="text-error">重複の可能性：{{ $suggestion->duplicate_note }}</span>@endif
                            @foreach ((array) $suggestion->sources as $url)<br>{{ \App\Support\UrlLink::html($url, 50) }}@endforeach
                        </td>
                        <td style="white-space:nowrap;">
                            @foreach (['accept' => '採用', 'reject' => '見送り'] as $action => $label)
                                <form method="POST" action="{{ route('topics.review', ['id' => $suggestion->id]) }}" style="display:inline;">
                                    @csrf
                                    @include('partials.selected-blog-field')
                                    <input type="hidden" name="action" value="{{ $action }}">
                                    <button type="submit" @class(['btn-secondary' => $action === 'reject'])>@include('partials.button-icon', ['to' => 'blogos']){{ $label }}</button>
                                </form>
                            @endforeach
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">確認待ちの子カテゴリの案はありません。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $pending->links() }}
    </section>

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
