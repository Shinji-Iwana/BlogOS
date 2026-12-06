{{--
    子カテゴリ案詳細（D-154-03）。URL は /categories/suggestions/{id}。子カテゴリ案一覧の ID から開く。

    「詳細」パネルに、案の内容を項目名と値の2列の表で出す（カテゴリ詳細の「詳細」パネルと同じ形）。
    子カテゴリの案で使う列を全て出す（記事の案だけで使う列（キーワード・検索意図・記事種類など）は、子カテゴリの案では空のため出さない）。
    題名の行の右端には DB（円柱）のアイコンだけを置く（BlogOS の DB の記事の題材の提案の詳細を開く。編集・削除のアイコンは出さない）。
    パネルの中の表の下の右端に「登録」「見送り」（確認待ちの案のときだけ）：
    ・登録：カテゴリ一覧の＋と同じカテゴリのポップアップ（新規のモード）を、案の親カテゴリ・名前・スラッグ・範囲（説明の欄）を入れて開く（開くだけのため、ボタンのアイコンは付けない。D-121-01）。
      ポップアップの「登録」で WordPress にカテゴリを作り、案を「採用」にして、この画面に戻る（D-152-01・D-152-02）。
    ・見送り：記事の企画と同じ送り先（topics.review。BlogOS の中の案の状態だけを変え、WordPress は変えない）。
    案に付いていた最初の記事の案（以前の AI の出力。D-149-01 で出さなくなった）は、見送りにし、案を結ぶ列もなくした（D-157-01）。
--}}

@extends('layouts.app')

@section('content')

    <h1>子カテゴリ案：{{ $suggestion->title }}</h1>

    <p><a href="{{ route('categories.suggestions.index') }}">子カテゴリ案一覧</a></p>

    @php
        $registerFailed = old('_form') === 'category-create' && $errors->any();
        $pending = $suggestion->status === \App\Enums\SuggestionStatus::Pending;
        $rows = [
            'ID'                   => (string) $suggestion->id,
            '親カテゴリ'           => $suggestion->category
                ? new \Illuminate\Support\HtmlString('<a href="' . e(route('categories.show', ['id' => $suggestion->category->id])) . '">' . e($suggestion->category->pathName()) . '</a>')
                : '',
            '名前'                 => (string) $suggestion->title,
            'スラッグ'             => (string) $suggestion->slug,
            '範囲'                 => (string) $suggestion->scope,
            'ロードマップの中の位置' => (string) $suggestion->roadmap_step,
            '優先度'               => \App\Models\TopicSuggestion::PRIORITIES[$suggestion->priority] ?? (string) $suggestion->priority,
            '理由'                 => (string) $suggestion->reason,
            '重複の可能性'         => (string) $suggestion->duplicate_note,
            '根拠'                 => new \Illuminate\Support\HtmlString(collect((array) $suggestion->sources)->map(fn ($url) => (string) \App\Support\UrlLink::html((string) $url))->implode('<br>')),
            '状態'                 => $suggestion->status?->label() ?? '',
            'AI の生成'            => $suggestion->ai_generation_id
                ? new \Illuminate\Support\HtmlString('<a href="' . e(route('ai.generations.show', ['id' => $suggestion->ai_generation_id])) . '">#' . e($suggestion->ai_generation_id) . '</a>')
                : '',
            '登録・見送りにした人'   => (string) ($suggestion->reviewer?->name ?? ''),
            '登録・見送りにした日時' => $suggestion->reviewed_at ? \App\Support\DisplayTime::format($suggestion->reviewed_at) : '',
            '作成日時'             => $suggestion->created_at ? \App\Support\DisplayTime::format($suggestion->created_at) : '',
            '更新日時'             => $suggestion->updated_at ? \App\Support\DisplayTime::format($suggestion->updated_at) : '',
        ];
    @endphp

    {{-- 「登録」のポップアップの誤りは、ポップアップの中に出す（D-128-03 と同じ） --}}
    @unless ($registerFailed)
        @include('partials.flash')
    @endunless

    <section class="panel">
    @include('partials.panel-title', [
        'title'   => '詳細',
        'dbUrl'   => route('database.blogos-db.show', ['table' => 'topic_suggestions', 'id' => $suggestion->id]),
        'dbTitle' => '記事の題材の提案詳細',
    ])
    <table class="data detail-table">
        @foreach ($rows as $rowLabel => $rowValue)
            <tr>
                <th>{{ $rowLabel }}</th>
                <td @if (in_array($rowLabel, ['範囲', '理由', '重複の可能性'], true)) style="white-space:pre-wrap;" @endif>{{ $rowValue }}</td>
            </tr>
        @endforeach
    </table>
    @if ($pending)
        <div class="panel-actions">
            {{-- 登録：カテゴリのポップアップを新規のモードで、案の値を入れて開く（開くだけのため、ボタンのアイコンは付けない。D-121-01・D-152-01） --}}
            <button type="button" data-modal-open="category-create-modal" data-modal-mode="create" data-category-prefill="{{ json_encode([
                'parent'      => $suggestion->category?->wordpress_id ?? 0,
                'name'        => $suggestion->title,
                'slug'        => $suggestion->slug,
                'description' => $suggestion->scope,
                'suggestion'  => $suggestion->id,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}">登録</button>
            <form method="POST" action="{{ route('topics.review', ['id' => $suggestion->id]) }}">
                @csrf
                @include('partials.selected-blog-field')
                <input type="hidden" name="action" value="reject">
                <button type="submit" class="btn-secondary">@include('partials.button-icon', ['to' => 'blogos'])見送り</button>
            </form>
        </div>
    @endif
    </section>

    {{-- 「登録」のポップアップ（カテゴリ一覧の＋と同じ、カテゴリのポップアップ。新規のモード。D-152-01）。パネルの外に置く。
         ほかの画面で採用・見送りにした後に送って戻ったときも、誤りを出すため、いつも置く --}}
    @include('categories.partials.create-modal', ['parents' => $parents])

@endsection
