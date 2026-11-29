{{--
    記事の一覧（投稿・固定ページ）。DBから表示し、WordPress APIは呼ばない
--}}

@extends('layouts.app')

@section('content')

    <h1>{{ $type === 'posts' ? '投稿' : '固定ページ' }}一覧</h1>

    <p>
        <a href="{{ route('articles.index', ['type' => $type === 'posts' ? 'pages' : 'posts']) }}">{{ $type === 'posts' ? '固定ページ' : '投稿' }}一覧へ</a>
        / <a href="{{ route('drafts.index') }}">編集案一覧</a>
    </p>

    @include('partials.flash')

    <form method="POST" action="{{ route('drafts.store') }}" style="margin-bottom:10px;">
        @csrf
        @include('partials.selected-blog-field')
        <input type="hidden" name="article_type" value="{{ $type }}">
        <button type="submit">@include('partials.button-icon', ['to' => 'blogos'])新しい{{ $type === 'posts' ? '投稿' : '固定ページ' }}の編集案を作る</button>
    </form>

    <form method="GET" action="{{ route('articles.index', ['type' => $type]) }}" class="panel">
        {{-- 記事の企画のカテゴリごとの記事種類の表から開いたときの絞り込み（D-83-01） --}}
        @if ($category || $kindLabel)
            <p>
                絞り込み：@if ($category)カテゴリ「{{ $category->name }}」（子カテゴリを含む）@endif @if ($kindLabel)記事種類「{{ $kindLabel }}」@endif
                / <a href="{{ route('articles.index', ['type' => $type]) }}">解除する</a>
            </p>
            @if ($category)<input type="hidden" name="category_id" value="{{ $category->id }}">@endif
            @if ($kindLabel)<input type="hidden" name="kind" value="{{ $filters['kind'] }}">@endif
        @endif
        <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="タイトル・スラッグ">
        <select name="status">
            <option value="">ステータス：すべて</option>
            @foreach (['publish', 'future', 'draft', 'pending', 'private', 'trash'] as $status)
                <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ $status }}</option>
            @endforeach
        </select>
        <select name="work_status">
            <option value="">作業状態：すべて</option>
            @foreach ($workStatuses as $workStatus)
                <option value="{{ $workStatus->value }}" @selected(($filters['work_status'] ?? '') === $workStatus->value)>{{ $workStatus->label() }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn-secondary">絞り込む</button>
    </form>

    {{-- 一覧のパネル（表示件数の行・表・ページ送りをパネルの中に置く。D-142-01。BLOGOS_UI 3-8） --}}
    <section class="panel">
    @include('partials.panel-title', ['title' => '一覧'])
    {{-- 表示件数の行は全画面で共通（D-98-02）。WordPress側で完全に削除されたものは数えない --}}
    @include('partials.history-count', ['paginator' => $articles, 'order' => '公開日の新しい順'])
    <p class="text-muted">WordPress側で完全に削除されたものは含みません。</p>

    <div style="overflow-x:auto;">
        <table class="data">
            <thead>
                <tr>
                    <th>タイトル</th>
                    <th>ステータス</th>
                    <th>記事種類</th>
                    <th>作業状態</th>
                    <th>編集案</th>
                    <th>公開日</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($articles as $article)
                    <tr>
                        <td><a href="{{ route('articles.show', ['type' => $type, 'id' => $article->id]) }}">{{ $article->title_raw ?: '（タイトルなし）' }}</a></td>
                        <td>{{ $article->status }}</td>
                        <td>{{ $article->article_type }}</td>
                        <td>{{ \App\Enums\WorkStatus::tryFrom((string) $article->work_status)?->label() ?? '未着手' }}</td>
                        <td>
                            @if ($article->active_draft_id)
                                <a href="{{ route('drafts.edit', ['id' => $article->active_draft_id]) }}">#{{ $article->active_draft_id }}</a>
                            @endif
                        </td>
                        <td>{{ \App\Support\DisplayTime::format($article->wordpress_date_gmt, 'Y-m-d') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6">ありません。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $articles->links() }}
    </section>

@endsection
