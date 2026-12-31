{{--
    画像（D-32。画面の名前は D-174-04 で「画像一覧」から「画像」にした）：AI で図を作る（図の企画）・画像をアップロードする

    絞り込みは、ほかの一覧の画面と同じ「条件」パネル（種類・状態。「検索」で送る）にまとめ、
    「一覧」パネルの一番上に「検索条件」を出す（D-174-03。以前は種類・状態のリンク）。
    一覧パネルは、共通の一覧パネル（partials/list/list-panel）と同じ並び：検索条件 → 全○件 → 画像を並べた一覧 → 「全○件を表示」とページ送り。
    画像を並べる一覧のため、表示項目の設定（歯車）・DB のアイコンはない。
    画像を並べた部分は、ほかの一覧の表と同じ高さ（見出し1行＋折り返しのない1行×15行）に固定し、超える分は中でスクロールする（D-218-02。以前は高さを決めていなかった）。
    画像のアップロードは、一覧パネルの題名の行のアップロードのアイコンから開く、画像のポップアップ（新規のモード）にした（D-174-01・D-174-02。以前は画面の中の枠）
    図を AI で作る欄は、一覧パネルの題名の行の AI（OpenAI）のアイコン「企画」から開く、図の企画のポップアップ（共通の AI のポップアップ）にした（D-175-01・D-175-02。以前は画面の中の「AI で図を作る」の枠）
    一覧には、BlogOS の画像に加えて、BlogOS の画像とつながっていない WordPress のメディアの画像（BlogOS を通さずに WordPress で入れたもの）も出し、
    条件に「出どころ」を足した（D-191-01。以前は BlogOS の画像だけ）。メディアの行は、押すとメディアの詳細を開く。メディアには種類・状態がないため、種類か状態で絞り込むと出ない
--}}

@extends('layouts.app')

@section('content')

    <h1>画像</h1>

    <p>
        <a href="{{ route('images.eyecatches') }}">カテゴリごとのアイキャッチ</a>
    </p>

    @php
        $popupFailed = in_array(old('_form'), ['image-upload', 'image-design'], true) && $errors->any();
    @endphp
    {{-- 「企画」・アップロードのポップアップの誤りは、ポップアップの中に出す（D-128-03 と同じ） --}}
    @unless ($popupFailed)
        @include('partials.flash')
    @endunless
    @include('partials.ai-credit-notice')

    <p class="text-muted">
        図解・イラストは、一覧パネルの「企画」のアイコンから AI で作ります。スクリーンショット・実行結果は、実際の画面を撮って、一覧パネルのアップロードのアイコンから登録してください。
        確認済みにした画像を、WordPress のメディアに登録して記事で使います。
        一覧には、WordPress のメディアにだけある画像（BlogOS を通さずに WordPress で入れたもの）も出します。
    </p>

    {{-- 条件（共通の条件パネル partials/list/filter-panel と同じ見た目。D-174-03） --}}
    <section class="panel list-filter-panel" id="images-filter">
        @include('partials.panel-title', ['title' => '条件'])
        <form method="GET" action="{{ route('images.index') }}">
            <div class="list-filter-grid">
                <div class="list-filter-field">
                    <label>
                        <span class="list-filter-label">種類</span>
                        <select name="kind">
                            <option value="">（指定なし）</option>
                            @foreach (\App\Enums\ImageKind::cases() as $option)
                                <option value="{{ $option->value }}" @selected($kind === $option)>{{ $option->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div class="list-filter-field">
                    <label>
                        <span class="list-filter-label">状態</span>
                        <select name="status">
                            <option value="">（指定なし）</option>
                            @foreach (\App\Enums\ImageStatus::cases() as $option)
                                <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div class="list-filter-field">
                    <label>
                        <span class="list-filter-label">出どころ</span>
                        <select name="origin">
                            <option value="">（指定なし）</option>
                            @foreach (\App\Enums\ImageOrigin::cases() as $option)
                                <option value="{{ $option->value }}" @selected($origin === $option)>{{ $option->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </div>
            <div class="list-filter-actions"><button type="submit" class="btn-secondary">検索</button></div>
        </form>
    </section>

    {{-- 一覧（共通の一覧パネルと同じ並び。並びは新しい順。題名の行の「企画」のアイコンで図の企画、アップロードのアイコンで画像のポップアップを開く。D-174-02・D-174-03・D-175-02） --}}
    <section class="panel list-panel" id="images-panel">
        @include('partials.panel-title', ['title' => '一覧', 'aiModal' => 'image-design-modal', 'aiTitle' => '企画', 'uploadModal' => 'image-upload-modal'])
        {{-- 検索条件：指定した項目だけを出す（指定なしの項目は出さない。どれも指定なしなら出さない。D-194-06） --}}
        @php $imageConditions = array_filter(['種類' => $kind?->label(), '状態' => $status?->label(), '出どころ' => $origin?->label()]); @endphp
        @if ($imageConditions !== [])
            <p class="list-conditions-title">検索条件</p>
            <table class="data detail-table list-conditions">
                @foreach ($imageConditions as $conditionName => $conditionValue)
                    <tr><th>{{ $conditionName }}</th><td>{{ $conditionValue }}</td></tr>
                @endforeach
            </table>
        @endif
        @include('partials.list.count', ['total' => $images->total()])
        @if ($images->isEmpty())
            <p>ありません。</p>
        @else
            {{-- ほかの一覧の表と同じ高さ（見出し1行＋折り返しのない1行×15行）に固定し、超える分は中でスクロール（D-218-02。高さは public/js/list-settings.js が決める） --}}
            <div class="list-table-scroll" data-list-scroll data-list-scroll-grid>
            <div style="display:flex; flex-wrap:wrap; gap:12px;">
                @foreach ($images as $image)
                    @if ($image instanceof \App\Models\Media)
                        {{-- WordPress のメディアにだけある画像（D-191-01）。押すとメディアの詳細を開く --}}
                        <div class="bordered" style="width:220px; padding:6px;">
                            <a href="{{ route('terms.edit', ['type' => 'media', 'id' => $image->id]) }}">
                                @if (filled($image->sizes['medium']['source_url'] ?? $image->source_url))
                                    <img src="{{ $image->sizes['medium']['source_url'] ?? $image->source_url }}" alt="{{ $image->alt_text }}" class="bg-subtle" style="width:100%; height:130px; object-fit:contain;" loading="lazy">
                                @else
                                    <div class="bg-subtle text-faint" style="height:130px; display:flex; align-items:center; justify-content:center;">画像なし</div>
                                @endif
                            </a>
                            <div style="font-size:13px;">
                                <a href="{{ route('terms.edit', ['type' => 'media', 'id' => $image->id]) }}">{{ $image->title_raw ?: '（タイトルなし）' }}</a><br>
                                WordPress のメディア #{{ $image->wordpress_id }} / <span class="text-muted">WordPress にだけある</span>
                            </div>
                        </div>
                        @continue
                    @endif
                    <div class="bordered" style="width:220px; padding:6px;">
                        <a href="{{ route('images.show', ['id' => $image->id]) }}">
                            @if ($image->hasFile())
                                <img src="{{ route('images.file', ['id' => $image->id]) }}?v={{ $image->updated_at?->timestamp }}" alt="{{ $image->alt }}" class="bg-subtle" style="width:100%; height:130px; object-fit:contain;" loading="lazy">
                            @elseif (filled($image->svg_source))
                                <img src="data:image/svg+xml;base64,{{ base64_encode($image->svg_source) }}" alt="{{ $image->alt }}" class="bg-subtle" style="width:100%; height:130px; object-fit:contain;">
                            @else
                                <div class="bg-subtle text-faint" style="height:130px; display:flex; align-items:center; justify-content:center;">画像なし</div>
                            @endif
                        </a>
                        <div style="font-size:13px;">
                            <a href="{{ route('images.show', ['id' => $image->id]) }}">{{ $image->title }}</a><br>
                            {{ $image->kind->label() }} / <span @class(['text-ok' => $image->isReady()])>{{ $image->status->label() }}</span>
                            @if ($image->media_id) / <span class="text-ok">WordPress 登録済み</span>@endif
                            @if ($image->variantOf)<br><span class="text-muted">「{{ $image->variantOf->title }}」の別の形式</span>@endif
                        </div>
                    </div>
                @endforeach
            </div>
            </div>
        @endif
        {{ $images->links('partials.list.pager') }}
    </section>
    @include('partials.list.fit-script')

    {{-- 図の企画（AI のモード）と画像のポップアップ（新規のモード）。パネルの切り抜きに閉じ込められないよう、パネルの外に置く --}}
    @include('images.partials.design-modal')
    @include('images.partials.upload-modal')
    @include('images.partials.resize-script')

@endsection
