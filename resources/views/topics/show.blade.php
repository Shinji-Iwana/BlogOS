{{--
    記事案詳細（D-158-01）。URL は /topics/{id}。記事案一覧の一覧パネルの ID から開く。形は子カテゴリ案詳細（D-154-03）と同じ。

    「詳細」パネルに、案の内容を項目名と値の2列の表で出す。
    記事の案で使う列を全て出す（子カテゴリの案だけで使う列（範囲）は出さない。比べる教材・リンクを置く集客記事は、収益記事の案のときだけ）。
    題名の行の右端には DB（円柱）のアイコンだけを置く（BlogOS の DB の記事の題材の提案の詳細を開く。編集・削除のアイコンは出さない）。
    パネルの中の表の下の右端に：
    ・「採用」「見送り」（確認待ちの案のときだけ）：送り先は topics.review（BlogOS の中の案の状態だけを変え、WordPress は変えない）。送った後は、この画面に戻る。
    ・「この案で新規記事を作る」（確認待ち・採用の案のとき）：AI で新規記事の案を作る画面を、案の値を入れて開く（開くだけのため、アイコンは付けない。D-121-01）。
--}}

@extends('layouts.app')

@section('content')

    <h1>記事案：{{ $suggestion->title }}</h1>

    <p><a href="{{ route('topics.index') }}">記事案一覧</a></p>

    @include('partials.flash')

    @php
        $status = $suggestion->status;
        $pending = $status === \App\Enums\SuggestionStatus::Pending;
        $usable = $pending || $status === \App\Enums\SuggestionStatus::Accepted;
        $revenue = $suggestion->article_type === 'revenue';
        $link = fn (string $url, string $text) => '<a href="' . e($url) . '">' . e($text) . '</a>';
        $rows = [
            'ID'           => (string) $suggestion->id,
            'カテゴリ'     => $suggestion->category
                ? new \Illuminate\Support\HtmlString($link(route('categories.show', ['id' => $suggestion->category->id]), $suggestion->category->pathName()))
                : '',
            '記事の案'     => (string) $suggestion->title,
            'スラッグ'     => (string) $suggestion->slug,
            'メインキーワード' => (string) $suggestion->main_keyword,
            'サブキーワード'   => implode(' / ', (array) $suggestion->sub_keywords),
            '検索意図'     => (string) $suggestion->search_intent,
            '記事種類'     => $suggestion->article_type ? ($types['types'][$suggestion->article_type] ?? $suggestion->article_type) : '',
            '細分類'       => $suggestion->article_subtype ? ($types['subtypes'][$suggestion->article_subtype] ?? $suggestion->article_subtype) : '',
            'ロードマップのステップ' => (string) $suggestion->roadmap_step,
        ];
        // 収益記事の案：比べる教材と、収益記事へのリンクを置く集客記事（D-83-04）
        if ($revenue) {
            // 教材がないときは、先に教材を登録・調査するよう赤で出す（なくした確認待ちのパネルと同じ。D-159-01）
            $rows['比べる教材'] = new \Illuminate\Support\HtmlString($materials->isEmpty()
                ? '<span class="text-error">なし（先に教材を登録・調査してください）</span>'
                : $materials->map(fn ($material) => $link(route('materials.edit', ['id' => $material->id]), $material->name))->implode(' / '));
            $rows['リンクを置く集客記事'] = new \Illuminate\Support\HtmlString($linkPosts->map(fn ($post) => $link(route('articles.show', ['type' => 'posts', 'id' => $post->id]), (string) $post->title_raw))->implode(' / '));
        }
        $rows += [
            '優先度'       => \App\Models\TopicSuggestion::PRIORITIES[$suggestion->priority] ?? (string) $suggestion->priority,
            '理由'         => (string) $suggestion->reason,
            '重複の可能性' => (string) $suggestion->duplicate_note,
            '根拠'         => new \Illuminate\Support\HtmlString(collect((array) $suggestion->sources)->map(fn ($url) => (string) \App\Support\UrlLink::html((string) $url))->implode('<br>')),
            '状態'         => $status?->label() ?? '',
            '作った編集案' => $suggestion->articleDraft
                ? new \Illuminate\Support\HtmlString($link(route('drafts.edit', ['id' => $suggestion->articleDraft->id]), '#' . $suggestion->articleDraft->id . ' ' . $suggestion->articleDraft->title_raw))
                : '',
            'AI の生成'    => $suggestion->ai_generation_id
                ? new \Illuminate\Support\HtmlString($link(route('ai.generations.show', ['id' => $suggestion->ai_generation_id]), '#' . $suggestion->ai_generation_id))
                : '',
            '採用・見送りにした人'   => (string) ($suggestion->reviewer?->name ?? ''),
            '採用・見送りにした日時' => $suggestion->reviewed_at ? \App\Support\DisplayTime::format($suggestion->reviewed_at) : '',
            '作成日時'     => $suggestion->created_at ? \App\Support\DisplayTime::format($suggestion->created_at) : '',
            '更新日時'     => $suggestion->updated_at ? \App\Support\DisplayTime::format($suggestion->updated_at) : '',
        ];
    @endphp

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
                <td @if (in_array($rowLabel, ['検索意図', '理由', '重複の可能性'], true)) style="white-space:pre-wrap;" @endif>{{ $rowValue }}</td>
            </tr>
        @endforeach
    </table>
    @if ($usable)
        <div class="panel-actions">
            {{-- この案で新規記事を作る：AI で新規記事の案を作る画面を開くだけ（アイコンは付けない。D-121-01） --}}
            <a href="{{ route('ai.generations.create', \App\Support\TopicLinks::newArticle($suggestion)) }}" class="button-link">この案で新規記事を作る</a>
            @if ($pending)
                @foreach (['accept' => '採用', 'reject' => '見送り'] as $action => $label)
                    <form method="POST" action="{{ route('topics.review', ['id' => $suggestion->id]) }}">
                        @csrf
                        @include('partials.selected-blog-field')
                        <input type="hidden" name="action" value="{{ $action }}">
                        <button type="submit" @class(['btn-secondary' => $action === 'reject'])>@include('partials.button-icon', ['to' => 'blogos']){{ $label }}</button>
                    </form>
                @endforeach
            @endif
        </div>
    @endif
    </section>

@endsection
