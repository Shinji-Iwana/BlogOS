{{--
    WordPress の DB のテーブルの一覧（XServer情報の DB（WordPress）から開く。BlogOS の DB の全テーブルの一覧と同じ形。D-81）。読むだけ。
    条件パネル・一覧パネルは、表示項目の設定で決める（DB・テーブルごと。一覧パネルの設定（歯車）のアイコンのポップアップ。D-153。docs/BLOGOS_UI.md 3-9）。
    一覧の定義は App\Support\ListSettings\Definitions\WordPressDbList。1対1・1対多のテーブルは、つながりの定義（WordPressDatabaseTables::RELATIONS）から出す。
    最初の設定は、今の一覧の列（見出しは列名）と、今の文字の絞り込みの列を検索可にしたもの。関連のパネルからの column=value は、「検索条件」の表に出す。
    秘密の値の列（パスワードのハッシュなど）と、行によって値を隠す列（ユーザーのメタ情報の値など）は、表示項目に選べない
--}}

@extends('layouts.app')

@section('content')

    <h1>@include('partials.db-title-icon', ['to' => \App\Support\ButtonIcon::WORDPRESS]){{ $label ? "{$label}（{$table}）" : $table }}</h1>

    {{-- 上のリンクは「○○へ」（D-129-01）。どの DB を見ているかは、リンクの下の黄色の注意に出す（D-129-03） --}}
    <p><a href="{{ route('server.index') }}">XServer情報へ</a></p>
    <p class="text-warn">DB：{{ $schema }}（WordPress の DB。読むだけで、書き換えません）</p>

    @include('partials.flash')

    {{-- 条件パネル：検索可にした項目だけ（1つもなければ出さない。D-153-06） --}}
    @include('partials.list.filter-panel', ['list' => $list])

    @include('partials.list.list-panel', ['list' => $list])

@endsection
