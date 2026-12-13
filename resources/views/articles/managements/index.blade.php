{{--
    管理情報一覧（D-185-01。タグ一覧 tags/index と同じ形）。メニューの「記事 → 管理情報」から開く

    条件パネル・一覧パネルの表は、表示項目の設定で決める（一覧パネルの設定（歯車）のアイコンのポップアップ。D-153。docs/BLOGOS_UI.md 3-9）。
    一覧の定義は App\Support\ListSettings\Definitions\ManagementList（行：選択中のブログの記事の管理情報。並べ替えていないときは更新日時の新しい順）。
    ID から、管理情報詳細（/articles/managements/{id}）を開く。管理情報の更新は、詳細の編集のアイコンから。
    管理情報の行は、記事の詳細の「管理情報を作る」か、管理情報の案の確認の「登録」で作る（一覧に新規（＋）のアイコンはない）。
    一覧のパネルの題名の行の右端は、DB（BlogOS の DB の記事の管理情報の一覧。検索条件を引き継ぐ）→ 設定（歯車）。
    一覧のパネルの下に、履歴パネル（検索条件に合う管理情報の変更履歴。partials/list/list-panel が出す。D-153-12）。
    上のリンクは、管理情報の案の確認（以前はメニューの「記事 → 管理情報の案の確認」。D-185-05）。
--}}

@extends('layouts.app')

@section('content')

    <h1>管理情報一覧</h1>

    <p><a href="{{ route('management-suggestions.index') }}">管理情報の案の確認</a></p>

    @include('partials.flash')

    {{-- 条件パネル：検索可にした項目だけ（1つもなければ出さない。D-153-06） --}}
    @include('partials.list.filter-panel', ['list' => $list])

    @include('partials.list.list-panel', [
        'list'    => $list,
        'dbUrl'   => route('database.blogos-db.index', ['table' => 'article_managements']),
        'dbTitle' => '記事の管理情報一覧',
    ])

@endsection
