{{--
    AI稼働状況：○○（役の詳細。D-169-01）

    ・画像：その役が動いているときの画像（画像詳細の「画像」パネルと同じ形）
    ・実行元：その役が受け持つ実行モードと、どこから実行するか（App\Support\AiCrewCatalog）。
      共通の一覧パネルと同じ並び（全○件 → 表 → 「全○件を表示」とページ送り）。実行モードと「詳細」は、詳細仕様（AI稼働状況：○○：詳細仕様）を開く
--}}

@extends('layouts.app')

@section('content')

    <h1>AI稼働状況：{{ $crew['doing'] }}</h1>

    <p><a href="{{ route('ai.crew.index') }}">AI稼働状況</a></p>

    <section class="panel">
        @include('partials.panel-title', ['title' => '画像'])
        <img src="{{ $crew['image'] }}" alt="{{ $crew['doing'] }}の画像" class="bordered crew-catalog-photo">
    </section>

    <section class="panel list-panel" id="ai-crew-sources-panel">
        @include('partials.panel-title', ['title' => '実行元'])
        @include('partials.list.count', ['total' => $sources->total()])
        <div class="list-table-scroll" data-list-scroll>
            <table class="data list-table" style="width:100%;">
                <thead>
                    <tr><th>実行モード</th><th>どこから実行するか</th><th class="list-col-actions">操作</th></tr>
                </thead>
                <tbody>
                    @forelse ($sources as $source)
                        @php $sourceUrl = route('ai.crew.source', ['member' => $crew['key'], 'source' => $source['key']]); @endphp
                        <tr>
                            <td data-label="実行モード" style="white-space:nowrap;"><a href="{{ $sourceUrl }}">{{ $source['label'] }}</a></td>
                            <td data-label="どこから実行するか">{{ $source['from'] }}</td>
                            <td data-label="操作" class="list-col-actions"><a href="{{ $sourceUrl }}" class="btn-secondary panel-icon-link crew-source-detail">詳細</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="3">{{ $crew['key'] === \App\Support\AiCrewCatalog::REST ? 'ありません（どの役も、動いていないときはこの画像になります）。' : 'ありません。' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $sources->links('partials.list.pager') }}
    </section>
    {{-- 15行を超える分を表の中でスクロールする動き（共通の一覧パネルと同じ。表示項目のポップアップがないため、ここで読み込む） --}}
    @once
        <script src="{{ asset('js/list-settings.js') }}?v={{ @filemtime(public_path('js/list-settings.js')) }}" defer></script>
    @endonce

@endsection
