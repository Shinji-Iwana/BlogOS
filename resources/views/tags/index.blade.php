{{--
    タグの一覧（D-161-01。カテゴリ一覧 categories/index と同じ形）

    条件パネル・一覧パネルの表は、表示項目の設定で決める（一覧パネルの設定（歯車）のアイコンのポップアップ。D-153。docs/BLOGOS_UI.md 3-9）。
    一覧の定義は App\Support\ListSettings\Definitions\TagList（行：選択中のブログのタグ。並べ替えていないときは名前の順）。
    最初の設定は ID・名前・スラッグ・記事（記事の数）。ID から、タグの詳細（/tags/{id}）を開く。各タグの更新・削除（WordPress へ反映）は、詳細の編集・削除のアイコンから。
    一覧のパネルの題名の行の右端は、新規（＋。タグのポップアップを新規のモードで開いて、WordPress にタグを作る）→ DB（BlogOS の DB のタグの一覧。検索条件を引き継ぐ）→ 設定（歯車）。
    カテゴリ一覧と違い、企画（AI）のアイコンはない（タグの企画の機能がまだないため）。上のリンクもない。
    一覧のパネルの下に、変更履歴パネル（検索条件に合うタグの変更履歴。partials/list/list-panel が出す。D-153-12）。
--}}

@extends('layouts.app')

@section('content')

    <h1>タグ</h1>

    @php $tagCreateFailed = old('_form') === 'tag-create' && $errors->any(); @endphp
    {{-- 新規のポップアップの誤りは、ポップアップの中に出す（D-128-03 と同じ） --}}
    @unless ($tagCreateFailed)
        @include('partials.flash')
    @endunless

    {{-- 条件パネル：検索可にした項目だけ（1つもなければ出さない。D-153-06） --}}
    @include('partials.list.filter-panel', ['list' => $list])

    @include('partials.list.list-panel', [
        'list'        => $list,
        'createModal' => 'tag-create-modal',
        'dbUrl'       => route('database.blogos-db.index', ['table' => 'tags']),
        'dbTitle'     => 'タグ一覧',
    ])

    {{-- タグのポップアップ（新規のモード） --}}
    @include('tags.partials.create-modal')

@endsection
