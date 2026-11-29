{{--
    編集案一覧
--}}

@extends('layouts.app')

@section('content')

    <h1>編集案一覧</h1>

    <p>
        <a href="{{ route('articles.index', ['type' => 'posts']) }}">投稿一覧</a>
        / <a href="{{ route('push-operations.index') }}">WordPress反映履歴一覧</a>
        / <a href="{{ route('drafts.link-switch') }}">リンクの切り替え</a>
        / 
        @if ($includeClosed)
            <a href="{{ route('drafts.index') }}">作業中のものだけ表示する</a>
        @else
            <a href="{{ route('drafts.index', ['all' => 1]) }}">反映済み・破棄したものも表示する</a>
        @endif
    </p>

    @include('partials.flash')

    {{-- 一覧のパネル（表示件数の行・表・ページ送りをパネルの中に置く。D-142-01。BLOGOS_UI 3-8） --}}
    <section class="panel">
    @include('partials.panel-title', ['title' => '一覧'])
    @include('partials.history-count', ['paginator' => $drafts, 'order' => '更新の新しい順'])
    <div style="overflow-x:auto;">
        <table class="data">
            <thead>
                <tr><th>#</th><th>タイトル</th><th>対象</th><th>状態</th><th>改修範囲</th><th>作成元</th><th>更新</th></tr>
            </thead>
            <tbody>
                @forelse ($drafts as $draft)
                    <tr>
                        <td><a href="{{ route('drafts.edit', ['id' => $draft->id]) }}">{{ $draft->id }}</a></td>
                        <td>{{ $draft->title_raw ?: '（タイトルなし）' }}</td>
                        <td>{{ $draft->isNewArticle() ? '新規の' : '既存の' }}{{ $draft->target_type->label() }}</td>
                        <td>{{ $draft->state->label() }}</td>
                        <td>{{ $draft->revision_scope?->label() }}</td>
                        <td>{{ $draft->origin->label() }}（{{ $draft->creator?->name ?? '-' }}）</td>
                        <td>{{ \App\Support\DisplayTime::format($draft->updated_at) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7">ありません。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $drafts->links() }}
    </section>

@endsection
