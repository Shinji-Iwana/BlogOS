{{--
    画像（D-32。画面の名前は D-174-04 で「画像一覧」から「画像」にした）：AI で図を作る・画像をアップロードする

    絞り込みは、ほかの一覧の画面と同じ「条件」パネル（種類・状態。「検索」で送る）にまとめ、
    「一覧」パネルの一番上に「検索条件」を出す（D-174-03。以前は種類・状態のリンク）。
    一覧パネルは、共通の一覧パネル（partials/list/list-panel）と同じ並び：検索条件 → 全○件 → 画像を並べた一覧 → 「全○件を表示」とページ送り。
    画像を並べる一覧のため、15行のスクロール・表示項目の設定（歯車）・DB のアイコンはない。
    画像のアップロードは、一覧パネルの題名の行のアップロードのアイコンから開く、画像のポップアップ（新規のモード）にした（D-174-01・D-174-02。以前は画面の中の枠）
--}}

@extends('layouts.app')

@section('content')

    <h1>画像</h1>

    <p>
        <a href="{{ route('images.eyecatches') }}">カテゴリごとのアイキャッチ</a>
        / <a href="{{ route('images.legacy') }}">古い画像（/wp-content/img/）の移し替え</a>
    </p>

    @php
        $uploadFailed = old('_form') === 'image-upload' && $errors->any();
    @endphp
    {{-- アップロードのポップアップの誤りは、ポップアップの中に出す（D-128-03 と同じ） --}}
    @unless ($uploadFailed)
        @include('partials.flash')
    @endunless
    @include('partials.ai-credit-notice')

    <p class="text-muted">
        図解は AI が SVG で作り、画面で確かめて PNG にします。例え話・概念のイメージなど、イラストの方が伝わる場合は、AI がイラストを選び、画像モデルで作ります（もう一方の形式でも作って比べられます）。
        スクリーンショット・実行結果は、実際の画面を撮って、一覧パネルのアップロードのアイコンから登録してください。確認済みにした画像を、WordPress のメディアに登録して記事で使います。
    </p>

    <fieldset style="max-width:560px;">
        <legend>AI で図を作る</legend>
        <form method="POST" action="{{ route('images.design') }}">
            @csrf
            @include('partials.selected-blog-field')
            {{-- アップロードのポップアップの誤りで戻ったときは、そちらの値を入れない --}}
            <p><label>図の名前<br><input type="text" name="title" value="{{ $uploadFailed ? '' : old('title') }}" style="width:100%;" required placeholder="例：addEventListener の処理の流れ"></label></p>
            <p><label>どんな図か<br><textarea name="description" rows="4" style="width:100%;" required placeholder="例：ボタンをクリックしてから、イベントが発生し、登録した関数が呼ばれるまでの流れ">{{ $uploadFailed ? '' : old('description') }}</textarea></label></p>
            <p>
                形式：
                @foreach ($formats as $value => $label)
                    <label><input type="radio" name="format" value="{{ $value }}" @checked(old('format', 'auto') === $value)> {{ $label }}</label>
                @endforeach
            </p>
            <p><label>図を載せる記事（任意。<code>posts:ID</code>）<input type="text" name="target" value="{{ old('target', $target) }}" style="width:140px;" placeholder="posts:123"></label></p>
            <p><label>補足（任意）<br><textarea name="notes" rows="2" style="width:100%;">{{ old('notes') }}</textarea></label></p>
            @include('materials.partials.method', ['method' => config('blogos.ai.methods.image_design', 'manual'), 'prefix' => 'design'])
            @if ($api['configured'])
                <p class="text-muted">AI がイラストを選んだ場合、API実行なら続けて画像モデル（{{ $api['imageModel'] }} / {{ $api['quality'] }}）で作ります（1枚あたり数セント〜）。@include('partials.ai-cost-line')</p>
            @endif
            <button type="submit">@include('partials.button-icon', ['to' => 'blogos'])図を作る</button>
        </form>
    </fieldset>

    {{-- 条件（共通の条件パネル partials/list/filter-panel と同じ見た目。D-174-03） --}}
    <section class="panel list-filter-panel" id="images-filter">
        @include('partials.panel-title', ['title' => '条件'])
        <form method="GET" action="{{ route('images.index') }}">
            <div class="list-filter-grid">
                <div class="list-filter-field">
                    <label>
                        <span class="list-filter-label">種類</span>
                        <select name="kind">
                            <option value="">全て</option>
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
                            <option value="">全て</option>
                            @foreach (\App\Enums\ImageStatus::cases() as $option)
                                <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </div>
            <div class="list-filter-actions"><button type="submit" class="btn-secondary">検索</button></div>
        </form>
    </section>

    {{-- 一覧（共通の一覧パネルと同じ並び。並びは新しい順。題名の行のアップロードのアイコンで、画像のポップアップを開く。D-174-02・D-174-03） --}}
    <section class="panel list-panel" id="images-panel">
        @include('partials.panel-title', ['title' => '一覧', 'uploadModal' => 'image-upload-modal'])
        <p class="list-conditions-title">検索条件</p>
        <table class="data detail-table list-conditions">
            <tr><th>種類</th><td>{{ $kind?->label() ?? '全て' }}</td></tr>
            <tr><th>状態</th><td>{{ $status?->label() ?? '全て' }}</td></tr>
        </table>
        <p class="list-count">全{{ number_format($images->total()) }}件</p>
        @if ($images->isEmpty())
            <p>ありません。</p>
        @else
            <div style="display:flex; flex-wrap:wrap; gap:12px;">
                @foreach ($images as $image)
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
        @endif
        {{ $images->links('partials.list.pager') }}
    </section>

    {{-- 画像のポップアップ（新規のモード）。パネルの切り抜きに閉じ込められないよう、パネルの外に置く --}}
    @include('images.partials.upload-modal')
    @include('images.partials.resize-script')

@endsection
