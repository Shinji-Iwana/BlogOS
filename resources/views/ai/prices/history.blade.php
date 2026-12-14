{{--
    OpenAI API料金表との同期履歴（ai_price_changes。メニューの「履歴 → OpenAI API料金表との同期履歴」。D-63-27）

    以前はAIの設定の画面の「料金表の変更の記録」。料金表は全ブログ共通（D-31-03）。確認待ち（値下がり）は、画面「AIの費用と残高」で反映する・しない（以前は画面「AIの設定」。D-189-03）。
--}}

@extends('layouts.app')

@section('content')

    <h1>OpenAI API料金表との同期履歴 @include('partials.tip', ['tip' => "API実行の料金表を、OpenAI の公式のページと照合して変えた記録です。\n値上がりは自動で反映し、値下がりは画面「AIの費用と残高」で確認してから反映します（確認待ちのものは、ここには出しません）。"])</h1>


    @include('partials.history-last', ['label' => '最後の照合', 'at' => $latestPriceCheck?->created_at, 'result' => $latestPriceCheck ? ($latestPriceCheck->succeeded() ? '成功' : '一部失敗') : null])

    {{-- 条件パネル・一覧パネルは、表示項目の設定で決める（一覧パネルの設定（歯車）のアイコン。D-153。docs/BLOGOS_UI.md 3-9） --}}
    @include('partials.flash')
    @include('partials.list.filter-panel', ['list' => $list])
    @include('partials.list.list-panel', ['list' => $list])

@endsection
