{{--
    管理情報詳細（D-185-01。アフィリエイト提携先詳細 materials/programs/show と同じ形）。URL は /articles/managements/{id}

    「詳細」パネル（項目名と値の表）の題名の行の右端に、編集（鉛筆）・DB（円柱）のアイコンを置く（BLOGOS_UI 2-5）。削除はない（管理情報を消す機能はない）。
    ・編集：管理情報のポップアップを編集のモードで開く（D-185-04。以前の記事の詳細の「管理情報」パネルのフォームと同じ項目）。送り先は PUT /articles/managements/{id}（managements.update）。
      BlogOS の中だけを変えるため、送るボタンのアイコンは BlogOS（4-4）。入力の誤りは、ポップアップを開いたままにして、ポップアップの中に出す（_form。D-128-03）
    ・DB：BlogOS の DB の記事の管理情報（article_managements）の詳細を開く

    「詳細」パネルの下の「履歴」パネルに、この管理情報の直近7日の変更履歴を出す（一覧パネルと同じ部品。一覧の定義は ManagementHistoryList。D-185-03）。
    以前の記事の詳細の「管理情報の変更履歴」パネル（全件）の代わり。全ての履歴は、DB のアイコンで開く DB確認の一覧で見る（D-162-01）。
--}}

@extends('layouts.app')

@section('content')

    @php
        $managementEditFailed = old('_form') === 'management-edit' && $errors->any();
        $typeLabel = fn (?string $value, array $labels) => $value === null || $value === '' ? null : (isset($labels[$value]) ? "{$labels[$value]}（{$value}）" : $value);
        $none = '<span class="text-muted">（なし）</span>';
        // 入力欄の値：誤りで戻ったときは送った値、ほかは今の値
        $editValue = fn (string $field, mixed $current) => $managementEditFailed ? old($field) : $current;
    @endphp

    <h1>管理情報：{{ $article->title_raw ?: '（タイトルなし）' }}</h1>

    <p><a href="{{ route('managements.index') }}">管理情報一覧</a></p>

    {{-- 編集のポップアップの誤りは、ポップアップの中に出す（D-128-03） --}}
    @unless ($managementEditFailed)
        @include('partials.flash')
    @endunless

    @if ($article->wordpress_deleted_at)
        <p class="text-error">記事は WordPress 側で完全に削除されています。</p>
    @endif

    {{-- 詳細（項目名と値の表） --}}
    <section class="panel">
    @include('partials.panel-title', [
        'title'     => '詳細',
        'editModal' => 'management-edit-modal',
        'dbUrl'     => route('database.blogos-db.show', ['table' => 'article_managements', 'id' => $management->id]),
        'dbTitle'   => '記事の管理情報詳細',
    ])
    <table class="data detail-table">
        <tr>
            <th>記事</th>
            <td>
                {{ $type === 'posts' ? '投稿' : '固定ページ' }}：<a href="{{ route('articles.show', ['type' => $type, 'id' => $article->id]) }}">{{ $article->title_raw ?: '（タイトルなし）' }}</a>
            </td>
        </tr>
        <tr><th>記事種類</th><td>{!! e($typeLabel($management->article_type, $articleTypes['types'])) ?: $none !!}</td></tr>
        <tr><th>細分類</th><td>{!! e($typeLabel($management->article_subtype, $articleTypes['subtypes'])) ?: $none !!}</td></tr>
        <tr><th>作業状態</th><td>{{ $management->work_status->label() }}</td></tr>
        <tr><th>主の検索意図</th><td style="white-space:pre-wrap;">{!! e($management->main_search_intent) ?: $none !!}</td></tr>
        <tr><th>副の検索意図</th><td style="white-space:pre-wrap;">{!! e(implode("\n", $management->sub_search_intents ?? [])) ?: $none !!}</td></tr>
        <tr><th>対象のバージョン</th><td>{!! e($management->target_versions) ?: $none !!}</td></tr>
        <tr><th>メインキーワード</th><td>{!! e($mainKeyword) ?: $none !!}</td></tr>
        <tr><th>サブキーワード</th><td style="white-space:pre-wrap;">{!! e(implode("\n", $subKeywords)) ?: $none !!}</td></tr>
        <tr><th>メモ</th><td style="white-space:pre-wrap;">{!! e($management->memo) ?: $none !!}</td></tr>
        <tr><th>更新日時</th><td>{{ \App\Support\DisplayTime::format($management->updated_at) }}</td></tr>
    </table>
    </section>

    {{-- 履歴：この管理情報の直近7日の変更履歴（一覧パネルと同じ部品。D-185-03） --}}
    <a id="history"></a>
    @include('partials.list.list-panel', [
        'list'        => $historyList,
        'title'       => '履歴',
        'dbUrl'       => route('database.blogos-db.index', ['table' => 'article_management_histories']),
        'dbTitle'     => '変更履歴一覧',
        'createModal' => null,
        'aiModal'     => null,
        'aiTitle'     => null,
        'rowActions'  => null,
        'before'      => null,
        'after'       => null,
    ])

    {{-- 管理情報のポップアップ（編集のモード。送るボタン「更新」は BlogOS の中だけを変える。BLOGOS_UI 4-2・4-4）。ironman のパネルの切り抜きに閉じ込められないよう、パネルの外に置く --}}
    <div id="management-edit-modal" class="blog-switch-modal site-modal" data-modal-mode="{{ \App\Support\ModalMode::EDIT }}" @if ($managementEditFailed) data-modal-autoopen @endif>
        <div class="blog-switch-dialog">
            @include('partials.modal-title', ['title' => '管理情報', 'tip' => "BlogOS の中だけで使う、記事の管理の情報です（WordPress には送りません）。\n記事種類・細分類は、ブログ別の定義（品質基準）から選びます。\n副の検索意図・サブキーワードは、1行に1つずつ入れます。"])

            @if ($managementEditFailed)
                <ul class="text-error">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            @endif

            <form method="POST" action="{{ route('managements.update', ['id' => $management->id]) }}">
                @csrf
                @method('PUT')
                @include('partials.selected-blog-field')
                <input type="hidden" name="_form" value="management-edit">

                {{-- 記事種類・細分類・作業状態は、左右に並べる（狭い画面では縦。D-104-01） --}}
                @php
                    $typeValue = (string) $editValue('article_type', $management->article_type);
                    $subtypeValue = (string) $editValue('article_subtype', $management->article_subtype);
                    $statusValue = (string) $editValue('work_status', $management->work_status->value);
                @endphp
                <div class="modal-field-row">
                    <label class="modal-field">
                        <span class="modal-label">記事種類</span>
                        @if ($articleTypes['types'] !== [])
                            <select name="article_type">
                                <option value="">（未設定）</option>
                                @foreach ($articleTypes['types'] as $value => $label)
                                    <option value="{{ $value }}" @selected($typeValue === (string) $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        @else
                            <input type="text" name="article_type" value="{{ $typeValue }}" maxlength="50">
                        @endif
                    </label>
                    <label class="modal-field">
                        <span class="modal-label">細分類</span>
                        @if ($articleTypes['subtypes'] !== [])
                            <select name="article_subtype">
                                <option value="">（なし）</option>
                                @foreach ($articleTypes['subtypes'] as $value => $label)
                                    <option value="{{ $value }}" @selected($subtypeValue === (string) $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        @else
                            <input type="text" name="article_subtype" value="{{ $subtypeValue }}" maxlength="50">
                        @endif
                    </label>
                    <label class="modal-field">
                        <span class="modal-label">作業状態</span>
                        <select name="work_status">
                            @foreach ($workStatuses as $workStatus)
                                <option value="{{ $workStatus->value }}" @selected($statusValue === $workStatus->value)>{{ $workStatus->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <label class="modal-field">
                    <span class="modal-label">主の検索意図</span>
                    <textarea name="main_search_intent" rows="2">{{ $editValue('main_search_intent', $management->main_search_intent) }}</textarea>
                </label>
                <label class="modal-field">
                    <span class="modal-label">副の検索意図（1行に1つ）</span>
                    <textarea name="sub_search_intents" rows="3">{{ $editValue('sub_search_intents', implode("\n", $management->sub_search_intents ?? [])) }}</textarea>
                </label>
                <label class="modal-field">
                    <span class="modal-label">対象のバージョン（任意） @include('partials.tip', ['tip' => "記事が扱う言語・フレームワーク・試験などのバージョンです（例：JavaScript ES2022、Laravel 11）。\n教材のバージョンと比べて、紹介する教材を判断するのに使います。"])</span>
                    <input type="text" name="target_versions" value="{{ $editValue('target_versions', $management->target_versions) }}" maxlength="1000">
                </label>
                <label class="modal-field">
                    <span class="modal-label">メインキーワード</span>
                    <input type="text" name="main_keyword" value="{{ $editValue('main_keyword', $mainKeyword) }}" maxlength="191">
                </label>
                <label class="modal-field">
                    <span class="modal-label">サブキーワード（1行に1つ）</span>
                    <textarea name="sub_keywords" rows="3">{{ $editValue('sub_keywords', implode("\n", $subKeywords)) }}</textarea>
                </label>
                <label class="modal-field">
                    <span class="modal-label">メモ</span>
                    <textarea name="memo" rows="3">{{ $editValue('memo', $management->memo) }}</textarea>
                </label>

                <div class="blog-switch-actions">
                    @include('partials.modal-submit', ['mode' => \App\Support\ModalMode::EDIT, 'submitIcon' => \App\Support\ButtonIcon::BLOGOS])
                    <button type="button" class="btn-secondary" data-modal-close>キャンセル</button>
                </div>
            </form>
        </div>
    </div>

@endsection
