{{--
    AI実行記録の一覧（D-07-04）
--}}

@extends('layouts.app')

@section('content')

    <h1>AI実行履歴</h1>

    @include('partials.flash')

    @include('partials.ai-credit-notice')

    {{-- 条件パネル・一覧パネルは、表示項目の設定で決める（一覧パネルの設定（歯車）のアイコン。D-153。docs/BLOGOS_UI.md 3-9） --}}
    @include('partials.list.filter-panel', ['list' => $list])
    @include('partials.list.list-panel', ['list' => $list, 'title' => '一覧'])

@endsection
