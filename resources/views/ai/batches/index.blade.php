{{--
    まとめて実行の一覧（手動のまとめて実行と、自動の再評価。D-25）
--}}

@extends('layouts.app')

@section('content')

    <h1>AIまとめて実行履歴一覧</h1>

    <p>
        <a href="{{ route('ai.batches.create', ['mode' => 'quality_diagnosis']) }}">品質診断をまとめて実行する</a>
        / <a href="{{ route('ai.batches.create', ['mode' => 'revision']) }}">記事改修をまとめて実行する</a>
        / <a href="{{ route('ai.batches.create', ['mode' => 'management_suggestion']) }}">管理情報の案をまとめて作る</a>
        / <a href="{{ route('ai.settings.edit') }}">AIの設定（自動の再評価）</a>
        / <a href="{{ route('ai.generations.index') }}">AI実行履歴一覧</a>
    </p>

    @include('partials.flash')

    {{-- 条件パネル・一覧パネルは、表示項目の設定で決める（一覧パネルの設定（歯車）のアイコン。D-153。docs/BLOGOS_UI.md 3-9） --}}
    @include('partials.list.filter-panel', ['list' => $list])
    @include('partials.list.list-panel', ['list' => $list, 'title' => '一覧'])

@endsection
