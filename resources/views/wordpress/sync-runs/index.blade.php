{{--
    WordPressとの同期履歴（sync_runs・sync_run_resources。メニューの「履歴 → WordPressとの同期履歴」）
    実行ごとに、実行時の情報だけを並べ、押すと対象ごとの表が開く（初めは全て閉じる。details）
--}}

@extends('layouts.app')

@section('content')

    <h1>WordPressとの同期履歴 @include('partials.tip', ['tip' => "選択中のブログの WordPress から、記事・カテゴリ・タグなどを取り込んだ記録です。\n実行の行を押すと、対象ごとの結果が開きます。"])</h1>


    @include('partials.history-last', ['label' => '最後の同期', 'at' => $latest?->started_at, 'result' => $latest?->status->label()])

    {{-- 条件パネル・一覧パネルは、表示項目の設定で決める（一覧パネルの設定（歯車）のアイコン。D-153。docs/BLOGOS_UI.md 3-9） --}}
    @include('partials.flash')
    @include('partials.list.filter-panel', ['list' => $list])
    @include('partials.list.list-panel', ['list' => $list, 'title' => '同期の記録'])

@endsection
