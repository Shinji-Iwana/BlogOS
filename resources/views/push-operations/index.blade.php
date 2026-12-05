{{--
    反映記録の一覧（wordpress_push_operations）

    条件パネル・一覧パネルの表は、表示項目の設定で決める（D-153。docs/BLOGOS_UI.md 3-9）。一覧の定義は App\Support\ListSettings\Definitions\PushOperationList。
    結果が確定していない記録の行は赤。変更履歴のテーブルがないため、変更履歴パネルは出さない（D-153-12）
--}}

@extends('layouts.app')

@section('content')

    <h1>WordPress反映履歴一覧</h1>

    <p>
        <a href="{{ route('drafts.index') }}">編集案一覧</a>
    </p>

    @include('partials.flash')

    {{-- 条件パネル：検索可にした項目だけ（1つもなければ出さない。D-153-06） --}}
    @include('partials.list.filter-panel', ['list' => $list])

    @include('partials.list.list-panel', ['list' => $list])

@endsection
