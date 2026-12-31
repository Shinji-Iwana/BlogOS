{{--
    アフィリエイト提携先の詳細（D-160-01）。カテゴリ詳細と同じ形。

    「詳細」パネル（項目名と値の表）の題名の行の右端に、編集（鉛筆）・DB（円柱）のアイコンを置く（BLOGOS_UI 2-5）。削除はない（プログラムを消す機能はない）。
    ・編集：アフィリエイト提携先のポップアップを編集のモードで開く（materials/programs/modal に $editProgram を渡す）。
      以前の一覧の行の「保存」と同じ項目（名前・教材の種類・状態・メモ・教材の種類もそろえる）を送り、詳細に戻る。
      入力の誤りは、ポップアップを開いたままにして、ポップアップの中に出す（_form。D-128-03）
    ・DB：BlogOS の DB の affiliate_programs の詳細を開く

    「詳細」パネルの下に、以前の一覧の「教材」「記事」の数の中身を出す。どれも一覧パネルと同じ部品（partials/list/list-panel。D-160-03）で、
    「検索条件」（アフィリエイト提携先：名前）・全○件・15行を超える分のスクロール・全○件中 a〜b件を表示とページ送り・設定（歯車）・DB のアイコンを出す（条件パネル・履歴パネルはなし）。
    ・教材：リンクのどれかがこのプログラムの教材（ID から教材の編集を開く。一覧の定義は ProgramMaterialList）
    ・記事（投稿）・記事（固定ページ）：本文にこのプログラムのリンクがある記事（WordPress で削除されたものを除く。ID から投稿詳細・固定ページ詳細を開く）。
      一覧は1つのテーブルだけを扱うため、投稿と固定ページで2つのパネルに分ける（一覧の定義は ProgramPostList・ProgramPageList）
    DB のアイコンは、BlogOS の DB の一覧を、そのパネルの行の ID の集まりを条件にして開く。
--}}

@extends('layouts.app')

@section('content')

    @php
        $programEditFailed = old('_form') === 'affiliate-program-edit' && $errors->any();
    @endphp

    <h1>アフィリエイト提携先：{{ $program->name }}</h1>

    <p><a href="{{ route('materials.programs.index') }}">アフィリエイト提携先一覧</a></p>

    {{-- 編集のポップアップの誤りは、ポップアップの中に出す（D-128-03） --}}
    @unless ($programEditFailed)
        @include('partials.flash')
    @endunless

    @if (! $program->isUsable() && $articleCount > 0)
        <p class="text-error">提携中でない（{{ $program->status->label() }}）プログラムのリンクが、{{ $articleCount }}件の記事に残っています。記事の改修で、別の教材に差し替えるか、紹介をやめてください。</p>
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
                @if ($program->status_changed_on)<br><span class="text-muted">{{ \App\Support\DisplayTime::date($program->status_changed_on) }} に変更</span>@endif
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

    {{-- 教材・記事（投稿）・記事（固定ページ）：一覧パネルと同じ部品（「検索条件」・全○件・15行を超える分のスクロール・ページ送り・設定・DB のアイコン。D-160-03。BLOGOS_UI 3-8） --}}
    @include('partials.list.list-panel', [
        'list'    => $materials,
        'title'   => '教材',
        'dbUrl'   => route('database.blogos-db.index', ['table' => 'materials']),
        'dbTitle' => '素材一覧',
    ])
    @include('partials.list.list-panel', [
        'list'    => $posts,
        'title'   => $posts->definition->panelTitle(),
        'dbUrl'   => route('database.blogos-db.index', ['table' => 'posts']),
        'dbTitle' => '投稿一覧',
    ])
    @include('partials.list.list-panel', [
        'list'    => $pages,
        'title'   => $pages->definition->panelTitle(),
        'dbUrl'   => route('database.blogos-db.index', ['table' => 'pages']),
        'dbTitle' => '固定ページ一覧',
    ])

    {{-- アフィリエイト提携先のポップアップ（編集のモード）。メニューの新規のポップアップと共通の部品。ironman のパネルの切り抜きに閉じ込められないよう、パネルの外に置く --}}
    @include('materials.programs.modal', ['editProgram' => $program])

@endsection
