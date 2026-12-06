{{--
    アフィリエイト提携先の詳細（D-160-01）。カテゴリ詳細と同じ形。

    「詳細」パネル（項目名と値の表）の題名の行の右端に、編集（鉛筆）・DB（円柱）のアイコンを置く（BLOGOS_UI 2-5）。削除はない（プログラムを消す機能はない）。
    ・編集：アフィリエイト提携先のポップアップを編集のモードで開く（materials/programs/modal に $editProgram を渡す）。
      以前の一覧の行の「保存」と同じ項目（名前・教材の種類・状態・メモ・教材の種類もそろえる）を送り、詳細に戻る。
      入力の誤りは、ポップアップを開いたままにして、ポップアップの中に出す（_form。D-128-03）
    ・DB：BlogOS の DB の affiliate_programs の詳細を開く

    「詳細」パネルの下に、以前の一覧の「教材」「記事」の数の中身を出す。
    ・教材：リンクのどれかがこのプログラムの教材（ID から教材の編集を開く）
    ・記事：本文にこのプログラムのリンクがある記事（WordPress で削除されたものを除く。ID から投稿詳細・固定ページ詳細を開く）
    どちらも、画面のために集めたもの（DB の一覧ではない）のため、表示項目の設定はしない（ListPage でページに分ける）。
--}}

@extends('layouts.app')

@section('content')

    @php
        $programEditFailed = old('_form') === 'affiliate-program-edit' && $errors->any();
        $materialPage = \App\Support\ListPage::of($materials, 'materials_page')->fragment('program-materials');
        $articlePage = \App\Support\ListPage::of($articles, 'articles_page')->fragment('program-articles');
    @endphp

    <h1>アフィリエイト提携先：{{ $program->name }}</h1>

    <p><a href="{{ route('materials.programs.index') }}">アフィリエイト提携先一覧</a></p>

    {{-- 編集のポップアップの誤りは、ポップアップの中に出す（D-128-03） --}}
    @unless ($programEditFailed)
        @include('partials.flash')
    @endunless

    @if (! $program->isUsable() && $articles->isNotEmpty())
        <p class="text-error">提携中でない（{{ $program->status->label() }}）プログラムのリンクが、{{ $articles->count() }}件の記事に残っています。記事の改修で、別の教材に差し替えるか、紹介をやめてください。</p>
    @endif

    {{-- 詳細（項目名と値の表） --}}
    <section class="panel">
    @include('partials.panel-title', [
        'title'     => '詳細',
        'editModal' => 'affiliate-program-edit-modal',
        'dbUrl'     => route('database.blogos-db.show', ['table' => 'affiliate_programs', 'id' => $program->id]),
        'dbTitle'   => 'アフィリエイトのプログラム詳細',
    ])
    <table class="data detail-table">
        <tr><th>名前</th><td>{{ $program->name }}</td></tr>
        <tr><th>ASP</th><td>{{ $program->asp }}</td></tr>
        <tr><th>識別子</th><td>{{ $program->program_key }}</td></tr>
        <tr><th>教材の種類</th><td>@if ($program->material_kind){{ $program->material_kind->label() }}@else<span class="text-muted">（決めない）</span>@endif</td></tr>
        <tr>
            <th>状態</th>
            <td>
                {{ $program->status->label() }}
                @if (! $program->isUsable())<span class="text-error">（紹介に使わない）</span>@endif
                @if ($program->status_changed_on)<br><span class="text-muted">{{ $program->status_changed_on->format('Y-m-d') }} に変更</span>@endif
            </td>
        </tr>
        <tr><th>メモ</th><td style="white-space:pre-wrap;">@if (($program->memo ?? '') === '')<span class="text-muted">（なし）</span>@else{{ $program->memo }}@endif</td></tr>
        <tr>
            <th>リンクの確認</th>
            <td>
                @if ($program->check_result)
                    <span @class(['text-error' => $program->check_result !== \App\Enums\AffiliateLinkCheckResult::Ok])>{{ $program->check_result->label() }}</span>
                    <span class="text-muted">（{{ \App\Support\DisplayTime::format($program->checked_at) }}）</span>
                    @if ($program->check_detail)<br>{{ $program->check_detail }}@endif
                    @if ($program->check_url)<br><span class="text-muted">{{ $program->check_url }}</span>@endif
                @else
                    <span class="text-muted">未確認（毎週月曜に、記事で使っている提携中・未確認のプログラムだけを確かめます）</span>
                @endif
            </td>
        </tr>
    </table>
    </section>

    {{-- 教材：リンクのどれかがこのプログラムの教材（以前の一覧の「教材」の数の中身） --}}
    <a id="program-materials"></a>
    <section class="panel">
    @include('partials.panel-title', ['title' => '教材'])
    @if ($materials->isEmpty())
        <p class="text-muted">このプログラムのリンクを持つ教材はありません。</p>
    @else
        @include('partials.history-count', ['paginator' => $materialPage, 'order' => '登録の順'])
        <div style="overflow-x:auto;">
            <table class="data">
                <thead><tr><th>ID</th><th>名前</th><th>種類</th><th>状態</th></tr></thead>
                <tbody>
                    @foreach ($materialPage as $material)
                        <tr>
                            <td><a href="{{ route('materials.edit', ['id' => $material->id]) }}">{{ $material->id }}</a></td>
                            <td>{{ $material->name }}</td>
                            <td>{{ $material->kind?->label() }}</td>
                            <td>{{ $material->status?->label() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $materialPage->links() }}
    @endif
    </section>

    {{-- 記事：本文にこのプログラムのリンクがある記事（以前の一覧の「記事」の数の中身） --}}
    <a id="program-articles"></a>
    <section class="panel">
    @include('partials.panel-title', ['title' => '記事'])
    @if ($articles->isEmpty())
        <p class="text-muted">本文にこのプログラムのリンクがある記事はありません。</p>
    @else
        @include('partials.history-count', ['paginator' => $articlePage, 'order' => '投稿・固定ページの順'])
        <div style="overflow-x:auto;">
            <table class="data">
                <thead><tr><th>ID</th><th>種類</th><th>タイトル</th><th>状態</th></tr></thead>
                <tbody>
                    @foreach ($articlePage as $article)
                        @php $isPost = $article instanceof \App\Models\Post; @endphp
                        <tr>
                            <td><a href="{{ route('articles.show', ['type' => $isPost ? 'posts' : 'pages', 'id' => $article->id]) }}">{{ $article->id }}</a></td>
                            <td>{{ $isPost ? '投稿' : '固定ページ' }}</td>
                            <td>{{ $article->title_raw }}</td>
                            <td>{{ \App\Support\PostStatus::label($article->status) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $articlePage->links() }}
    @endif
    </section>

    {{-- アフィリエイト提携先のポップアップ（編集のモード）。メニューの新規のポップアップと共通の部品。ironman のパネルの切り抜きに閉じ込められないよう、パネルの外に置く --}}
    @include('materials.programs.modal', ['editProgram' => $program])

@endsection
