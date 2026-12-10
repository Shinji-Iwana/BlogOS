{{--
    AI稼働状況（メニューの「管理 → AI稼働状況」。D-169-01）

    トップページの AI の稼働状況の役ごとに、動いているときの画像と状態（立案中など）を1組にして並べる（App\Support\AiCrewCatalog）。
    条件パネル・変更履歴パネルはなし。一覧パネルだけ（題名の行のアイコンはなし）。
    一覧パネルの中は、共通の一覧パネルと同じ並び：全○件 → 画像と状態の並び（画面「画像」の一覧パネルと同じ形）→「全○件を表示」とページ送り。
    最後に、どの役も動いていないときの「休憩中」の画像を出す（実行元はない。D-169-02）。
    画像か状態を押すと、役の詳細（AI稼働状況：○○）を開く
--}}

@extends('layouts.app')

@section('content')

    <h1>AI稼働状況 @include('partials.tip', ['tip' => "トップページの「AI CREW 稼働状況」の役ごとに、動いているときの画像と状態を並べます。\n最後の「休憩中」は、どの役も動いていないときの画像です。\n画像か状態を押すと、その役が受け持つ実行元（実行モード・どこから実行するか）を開きます。"])</h1>

    <section class="panel list-panel" id="ai-crew-panel">
        @include('partials.panel-title', ['title' => '一覧'])
        <p class="list-count">全{{ number_format($members->total()) }}件</p>
        <div class="crew-catalog-grid">
            @forelse ($members as $member)
                <div class="crew-catalog-card bordered">
                    <a href="{{ route('ai.crew.show', ['member' => $member['key']]) }}" class="crew-catalog-image">
                        <img src="{{ $member['image'] }}" alt="{{ $member['doing'] }}の画像" loading="lazy">
                    </a>
                    <a href="{{ route('ai.crew.show', ['member' => $member['key']]) }}" class="crew-catalog-state">{{ $member['doing'] }}</a>
                </div>
            @empty
                <p>ありません。</p>
            @endforelse
        </div>
        {{ $members->links('partials.list.pager') }}
    </section>

@endsection
