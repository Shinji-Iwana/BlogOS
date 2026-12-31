{{--
    画面「アニメーション」（ironman テーマのアニメーションの設定の一覧。メニューの「設定 → アニメーション」。D-198。以前は「画面のテーマ」のポップアップの中。D-73-02）

    項目ごとに、適用範囲・有効 / 無効（トグルボタンの形。D-219-01）・種類・負荷を出し、「操作」の列の「編集」のポップアップで有効・種類を変える（列の名前は D-219-02）。「全て動かす」「全て止める」で、まとめて変える。
    設定はこのブラウザだけに保存する（localStorage。機器ごとに選べるように）ため、有効・種類の値と、並べ替え・保存は public/js/animations.js が行う
    （サーバーは値を知らないので、共通の部品 partials/list/sortable-table は使わず、同じ見た目の表をここで作る）。
    項目・種類・説明・負荷は App\Support\Animations。
    受け取る値：$available（ironman を適用しているか。ほかのテーマでは、使えないことだけを出す）
--}}

@extends('layouts.app')

@section('content')

    @php
        $items = \App\Support\Animations::ITEMS;
        $scopes = \App\Support\Animations::SCOPES;
        $scopeTip = implode("\n", array_map(fn (array $scope) => "{$scope[0]}：{$scope[1]}", $scopes));
        // 一覧の JavaScript に渡す項目
        $animationData = [
            'defaults' => \App\Support\Animations::defaults(),
            'scopes'   => array_keys($scopes),
            'loads'    => \App\Support\Animations::LOADS,
            'items'    => array_map(fn (array $item) => [
                'label' => $item['label'],
                'scope' => $item['scope'],
                'load'  => $item['load'],
                'type'  => $item['init'][1] ?? null,
                'types' => array_map(fn (array $type) => $type[0], $item['types'] ?? []) ?: null,
                'when'  => array_map(fn (array $when) => $when[1], $item['when'] ?? []) ?: null,
            ], $items),
        ];
    @endphp

    @if (! $available)
        <h1>アニメーション</h1>
        <p>アニメーションの設定は、テーマ「ironman」を適用しているときだけ使えます。テーマは、メニューの「設定 → 画面のテーマ」で切り替えられます。</p>
    @else

    <h1>アニメーション @include('partials.tip', ['tip' => "ironman のテーマの、アニメーションの設定の一覧です。「編集」で、有効・無効と種類を変えられます。\nこのブラウザだけに保存します（機器ごとに選べます）。\nパソコンの「動きを減らす」設定にしている場合は、ここの設定にかかわらず止まります。"])</h1>

    <p class="text-ok" id="animation-flash" role="status" hidden></p>

    <section class="panel list-panel">
        @include('partials.panel-title', ['title' => '一覧'])
        @include('partials.list.count', ['total' => count($items)])
        <div class="list-table-scroll">
            <table class="data list-table" style="width:100%;">
                <thead>
                    <tr>
                        <th class="list-sortable"><a href="#" data-animation-sort="label" title="押すと並べ替え（昇順 → 降順 → 解除）">アニメーション</a></th>
                        <th class="list-sortable"><a href="#" data-animation-sort="scope" title="押すと並べ替え（昇順 → 降順 → 解除）">適用範囲</a> @include('partials.tip', ['tip' => $scopeTip])</th>
                        <th class="list-sortable list-col-toggle"><a href="#" data-animation-sort="enabled" title="押すと並べ替え（昇順 → 降順 → 解除）">有効 / 無効</a></th>
                        <th>種類</th>
                        <th class="list-sortable"><a href="#" data-animation-sort="load" title="押すと並べ替え（昇順 → 降順 → 解除）">負荷</a> @include('partials.tip', ['tip' => '動いている間に使う CPU の目安です（画面の大きさ・機器・種類で変わります）。'])</th>
                        <th class="list-col-actions">操作</th>
                    </tr>
                </thead>
                <tbody id="animation-rows">
                    {{-- 有効・種類は、初めの値を出しておき、このブラウザの値に JavaScript が書き換える --}}
                    @foreach ($items as $key => $item)
                        <tr data-key="{{ $key }}">
                            <td data-dim>
                                {{ $item['label'] }}
                                @if ($item['tip'] !== '')
                                    @include('partials.tip', ['tip' => $item['tip']])
                                @endif
                            </td>
                            <td data-label="適用範囲" data-dim>{{ $scopes[$item['scope']][0] }}</td>
                            <td data-dim data-cell="enabled" class="list-col-toggle">@include('partials.toggle-state', ['toggleState' => ['on' => (bool) $item['init'][0]]])</td>
                            <td data-dim data-cell="type">{{ isset($item['types']) ? $item['types'][$item['init'][1]][0] : '-' }}</td>
                            <td data-label="負荷" data-dim>{{ $item['load'] }}</td>
                            <td class="list-col-actions"><button type="button" class="btn-secondary" data-modal-open="animation-{{ $key }}-modal" data-modal-mode="edit">編集</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="animation-all">
            <button type="button" class="btn-secondary" data-modal-open="animation-all-on-modal">全て動かす</button>
            <button type="button" class="btn-secondary" data-modal-open="animation-all-off-modal">全て止める</button>
        </div>
    </section>

    {{-- 編集のポップアップ（項目ごと） --}}
    @foreach ($items as $key => $item)
        @php
            $link = \App\Support\Animations::compareLink($key);
        @endphp
        <div id="animation-{{ $key }}-modal" class="blog-switch-modal site-modal" data-modal-mode="edit">
            <div class="blog-switch-dialog">
                @include('partials.modal-title', ['title' => $item['label'], 'tip' => $item['tip']])
                <form data-animation-form="{{ $key }}" data-no-loading>
                    <p>
                        @include('partials.toggle', ['toggle' => ['name' => 'enabled', 'noValue' => true]])
                        @include('partials.tip', ['tip' => '外すと、この動きを止めます。種類の選び方は残ります。'])
                    </p>
                    @isset($item['types'])
                        <div class="modal-field animation-types" data-animation-types>
                            <span class="modal-label">{{ $item['type_label'] ?? '種類' }}</span>
                            @foreach ($item['types'] as $type => [$label, $description])
                                <label class="animation-type">
                                    <input type="radio" name="type" value="{{ $type }}">
                                    <span>
                                        {{ $label }}
                                        @if ($description !== '')
                                            <small class="text-muted">{{ $description }}</small>
                                        @endif
                                    </span>
                                </label>
                            @endforeach
                            @isset($item['when'])
                                <div class="animation-when" data-animation-when>
                                    @foreach ($item['when'] as $when => [$label, $short, $note])
                                        <div>
                                            <label><input type="checkbox" name="when" value="{{ $when }}"> {{ $label }}</label>
                                            @if ($note !== '')
                                                @include('partials.tip', ['tip' => $note])
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endisset
                        </div>
                    @endisset
                    @if ($link)
                        <p><a href="{{ $link['url'] }}" target="_blank" rel="noopener">{{ $link['label'] }}</a></p>
                    @endif
                    <div class="blog-switch-actions">
                        @include('partials.modal-submit', ['mode' => 'edit'])
                        <button type="button" class="btn-secondary" data-modal-close>キャンセル</button>
                    </div>
                </form>
            </div>
        </div>
    @endforeach

    {{-- 全て動かす・全て止めるの確認 --}}
    @foreach (['on' => ['全て動かす', 'アニメーションを、全て有効にしますか？', 'アークリアクターは「常に動かす」になります。ほかの種類の選び方は変わりません。'], 'off' => ['全て止める', 'アニメーションを、全て無効にしますか？', '種類の選び方は残ります。']] as $value => [$name, $question, $note])
        <div id="animation-all-{{ $value }}-modal" class="blog-switch-modal site-modal" data-modal-mode="switch">
            <div class="blog-switch-dialog">
                @include('partials.modal-title', ['title' => $name])
                <form data-animation-all="{{ $value }}" data-no-loading>
                    <p>{{ $question }}</p>
                    <p class="text-muted">{{ $note }}</p>
                    <div class="blog-switch-actions">
                        <button type="submit">@include('partials.button-icon', ['to' => \App\Support\ButtonIcon::BLOGOS]){{ $name }}</button>
                        <button type="button" class="btn-secondary" data-modal-close>キャンセル</button>
                    </div>
                </form>
            </div>
        </div>
    @endforeach

    <style>
        .animation-all { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8px; margin-top: 14px; }
        .animation-type { display: flex; align-items: flex-start; gap: 8px; margin: 6px 0; cursor: pointer; }
        .animation-type input { flex: none; margin-top: .35em; }
        .animation-type small { display: block; font-size: 12px; line-height: 1.5; }
        .animation-when { margin: 2px 0 0 26px; }
        .animation-when > div { margin: 4px 0; }
        .animation-types.is-disabled, .animation-when.is-disabled { opacity: .5; }
        .animation-types.is-disabled .animation-when.is-disabled { opacity: 1; }
        /* 狭い画面：1文字ずつ折れないようにする（足りない分は、表を横にスクロールする） */
        @media (max-width: 768px) {
            #animation-rows td[data-cell="type"] { min-width: 10em; }
            #animation-rows td:first-child { min-width: 9em; }
        }
    </style>
    <script type="application/json" id="animation-data">@json($animationData)</script>
    <script src="{{ asset('js/animations.js') }}?v={{ @filemtime(public_path('js/animations.js')) }}" defer></script>

    @endif

@endsection
