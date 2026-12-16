{{--
    記事のインデックスの登録状態（D-37）。記事の一覧は、共通の一覧パネル（partials/list/list-panel。一覧の定義は App\Support\ListSettings\Definitions\IndexStatusList。D-193-03）
--}}

@extends('layouts.app')

@section('content')

    <h1>インデックスの登録状態</h1>

    <p>
        <a href="{{ route('articles.titles') }}">タイトル・メタディスクリプションの改善の候補</a>
        / <a href="{{ route('ai.batches.create', ['mode' => 'revision', 'target' => 'not_indexed']) }}">インデックス未登録の記事をまとめて改修する</a>
    </p>

    @include('partials.flash')

    @unless ($configured)
        <p class="text-error">Search Console のプロパティが設定されていません。メニューの「設定 → Google → <a href="#" data-modal-open="google-search-console-modal">Search Console</a>」で選んでください。</p>
    @else
        <p class="text-muted">
            Search Console の URL 検査で、公開中の記事が Google に登録されているかを調べます（毎日 05:30 に、まだ調べていない記事・反映で変わった記事・前に調べてから日数が過ぎた記事を調べます）。
            今、調べる順番を待っている記事：{{ $due }}件。
        </p>
        <form method="POST" action="{{ route('google.index-status.run') }}" style="margin-bottom:8px;">
            @csrf
            @include('partials.selected-blog-field')
            <button class="btn-secondary" type="submit">@include('partials.button-icon', ['to' => 'blogos'])今すぐ調べる</button>
            <label><input type="checkbox" name="all" value="1"> 日数が過ぎていない記事も調べ直す</label>
        </form>
    @endunless

    <section class="panel">
    <h2>分類ごとの件数</h2>
    <ul>
        @foreach (\App\Enums\GoogleIndexCategory::cases() as $option)
            @if ($counts[$option->value] ?? 0)
                <li>
                    <a href="{{ route('google.index-status', ['category' => $option->value]) }}">{{ $option->label() }}</a>：{{ $counts[$option->value] }}件
                    @if ($option->advice())<br><span class="text-muted">{{ $option->advice() }}</span>@endif
                </li>
            @endif
        @endforeach
        @if ($counts['error'] ?? 0)<li class="text-error">調べられなかった：{{ $counts['error'] }}件</li>@endif
    </ul>
    </section>

    {{-- 記事の一覧：共通の一覧パネル（一覧の定義は IndexStatusList。全○件・見出しでの並べ替え・最初は分類の順（↑）・ページ送り。D-193-03。以前は決まった列の表） --}}
    @include('partials.list.list-panel', [
        'list'       => $statuses,
        'title'      => $category ? $category->label() . 'の記事' : '登録済み以外の記事',
        'dbUrl'      => route('database.blogos-db.index', ['table' => 'google_index_statuses']),
        'dbTitle'    => 'インデックスの登録状態',
        'before'     => 'google.partials.index-status-all-link',
        'rowActions' => ['heading' => '操作', 'view' => 'google.partials.index-status-action', 'with' => ['definition' => $statuses->definition]],
    ])

@endsection
