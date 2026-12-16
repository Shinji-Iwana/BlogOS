{{--
    記事の詳細（業務画面）。記事の内容（DB）、記事同士の関係、内部リンク、反映記録。
    「反映記録」パネルは、共通の一覧パネル（partials/list/list-panel。一覧の定義は App\Support\ListSettings\Definitions\ArticlePushOperationList。D-189-02）。
    画面の題名（記事のタイトル）の左に、記事のアイキャッチの画像を出す（なければ出さない。D-188-01）。
    管理情報（記事種類・作業状態・キーワード・検索意図など）は、管理情報詳細で見て更新する（上のリンク。D-185-04。以前はこの画面の「管理情報」パネルで更新し、「管理情報の変更履歴」パネルで履歴を見た）
--}}

@extends('layouts.app')

@section('content')

    <h1 class="article-title">@if ($featuredMedia)<img class="article-title-eyecatch" src="{{ $featuredMedia->source_url }}" alt="{{ $featuredMedia->alt_text ?: 'アイキャッチ' }}" title="アイキャッチ（#{{ $featuredMedia->wordpress_id }}）">@endif<span>{{ $article->title_raw ?: '（タイトルなし）' }}</span></h1>

    <p>
        {{-- 上のリンクは、一覧の名前（D-159-03）と管理情報詳細（D-185-04）。DB の値と変更履歴は、「詳細」パネルの DB のアイコンから開く（D-159-03） --}}
        <a href="{{ route('articles.index', ['type' => $type]) }}">{{ $isPost ? '投稿一覧' : '固定ページ一覧' }}</a>
        {{-- 管理情報詳細へのリンク。管理情報の行がない記事は、「管理情報を作る」で行を作って管理情報詳細を開く（下のフォーム。D-185-04） --}}
        @if ($management)
            / <a href="{{ route('managements.show', ['id' => $management->id]) }}">管理情報</a>
        @else
            / <button type="submit" form="management-create-form" class="btn-secondary">@include('partials.button-icon', ['to' => 'blogos'])管理情報を作る</button>
        @endif
        @if ($article->link)
            / <a href="{{ $article->link }}" target="_blank" rel="noopener noreferrer">WordPressで見る</a>
        @endif
    </p>
    @unless ($management)
        <form id="management-create-form" method="POST" action="{{ route('articles.management.store', ['type' => $type, 'id' => $article->id]) }}">
            @csrf
            @include('partials.selected-blog-field')
        </form>
    @endunless

    @include('partials.flash')

    @if ($article->wordpress_deleted_at)
        <p class="text-error"><strong>WordPress側で完全に削除されています。</strong></p>
    @endif

    {{-- 記事の詳細（項目名と値の表）。題名の行の右端のごみ箱のアイコンで、共通の削除のポップアップを開く（D-126-01。BLOGOS_UI 2-5）。
         作業中の編集案があっても削除でき、編集案は自動で破棄になる（D-125-02）。WordPress側で削除済みなら、アイコンは出さない --}}
    <section class="panel">
    @include('partials.panel-title', [
        'title'       => '詳細',
        'deleteModal' => $article->wordpress_deleted_at ? null : 'article-delete-modal',
        'dbUrl'       => route('database.blogos-db.show', ['table' => $type, 'id' => $article->id]),
        'dbTitle'     => $isPost ? '投稿詳細' : '固定ページ詳細',
    ])
    <table class="data">
        <tr><th>種類</th><td>{{ $isPost ? '投稿' : '固定ページ' }}（WordPress ID：{{ $article->wordpress_id }}）</td></tr>
        {{-- ステータスは日本語で出す（WordPress の値は、マウスを乗せると出る。D-82-05） --}}
        <tr><th>ステータス</th><td title="{{ $article->status }}">{{ \App\Support\PostStatus::label($article->status) }}</td></tr>
        <tr><th>スラッグ</th><td title="{{ $article->slug }}">{{ \App\Support\Slug::display($article->slug) }}</td></tr>
        {{-- 公開日と更新日、カテゴリとタグは、1行ずつに分ける（D-82-05） --}}
        <tr><th>公開日</th><td>{{ \App\Support\DisplayTime::format($article->wordpress_date_gmt) }}</td></tr>
        <tr><th>更新日</th><td>{{ \App\Support\DisplayTime::format($article->wordpress_modified_gmt) }}</td></tr>
        @if ($isPost)
            <tr><th>カテゴリ</th><td>{{ $article->categories->pluck('name')->implode('、') ?: 'なし' }}</td></tr>
            <tr><th>タグ</th><td>{{ $article->tags->pluck('name')->implode('、') ?: 'なし' }}</td></tr>
        @endif
        <tr><th>本文の文字数</th><td>{{ mb_strlen((string) $article->content_raw) }}</td></tr>
        <tr><th>メタディスクリプション（AIOSEO）</th><td>
            @if ($article->meta_description_raw !== null)
                {{ $article->meta_description_raw }}（{{ mb_strlen($article->meta_description_raw) }}文字）
            @elseif ($article->meta_description_rendered !== null)
                <strong class="text-error">未設定</strong>（AIOSEOが本文の冒頭から自動で作る説明：{{ $article->meta_description_rendered }}）
            @else
                取得していません（AIOSEOが無効か、まだ同期していません）
            @endif
        </td></tr>
    </table>
    </section>

    {{-- 編集案（削除は「詳細」パネルのごみ箱のアイコンへ移した。D-126-01） --}}
    <section class="panel">
    <h2>編集</h2>
    @if ($activeDraft)
        <p>作業中の編集案があります：<a href="{{ route('drafts.edit', ['id' => $activeDraft->id]) }}">編集案 #{{ $activeDraft->id }}（{{ $activeDraft->state->label() }}）</a></p>
    @elseif (! $article->wordpress_deleted_at)
        <form method="POST" action="{{ route('drafts.store') }}">
            @csrf
            @include('partials.selected-blog-field')
            <input type="hidden" name="article_type" value="{{ $type }}">
            <input type="hidden" name="article_id" value="{{ $article->id }}">
            <select name="revision_scope">
                @foreach (\App\Enums\RevisionScope::cases() as $scope)
                    <option value="{{ $scope->value }}">{{ $scope->label() }}</option>
                @endforeach
            </select>
            <button type="submit">@include('partials.button-icon', ['to' => 'blogos'])この記事の編集案を作る</button>
        </form>
    @endif

    {{-- 品質評価とBlogOSのAI機能（D-06-02、D-07-01〜D-07-03） --}}
    </section>
    {{-- 品質評価：共通の一覧パネル（一覧の定義は ArticleEvaluationList。D-193-01。以前は全○件・並べ替えのない表） --}}
    @include('partials.list.list-panel', [
        'list'    => $evaluationList,
        'title'   => '品質評価',
        'dbUrl'   => route('database.blogos-db.index', ['table' => 'article_evaluations']),
        'dbTitle' => '品質評価',
        'before'  => 'articles.partials.evaluation-links',
    ])

    {{-- AI実行履歴：この記事を対象にした AI の実行。共通の一覧パネル（一覧の定義は ArticleAiGenerationList。D-194-02。以前は「品質評価」パネルの中のリンクの列挙） --}}
    @include('partials.list.list-panel', [
        'list'    => $generationList,
        'title'   => 'AI実行履歴',
        'dbUrl'   => route('database.blogos-db.index', ['table' => 'ai_generations']),
        'dbTitle' => 'AIの生成',
    ])

    {{-- Googleの指標（保存済みのデータ。D-21-02〜D-21-04） --}}
    <section class="panel">
    <h2>Googleの指標</h2>
    @php
        $ga = $google['ga4']; $gaPrev = $googlePrevious['ga4'];
        $sc = $google['search_console']; $scPrev = $googlePrevious['search_console'];
        $ad = $google['adsense']; $adPrev = $googlePrevious['adsense'];
    @endphp
    {{-- 今の期間と、その前の28日を、列に分ける（以前は括弧の中に前の28日。D-82-05） --}}
    <table class="data">
        <thead>
            <tr>
                <th></th>
                <th>直近28日<br><span class="text-muted">{{ $googlePeriod[0]->toDateString() }}〜{{ $googlePeriod[1]->toDateString() }}</span></th>
                <th>その前の28日<br><span class="text-muted">{{ $googlePreviousPeriod[0]->toDateString() }}〜{{ $googlePreviousPeriod[1]->toDateString() }}</span></th>
            </tr>
        </thead>
        <tbody>
            <tr><th>表示回数（GA4）</th><td>{{ number_format((int) $ga->views) }}</td><td>{{ number_format((int) $gaPrev->views) }}</td></tr>
            <tr><th>セッション</th><td>{{ number_format((int) $ga->sessions) }}</td><td>{{ number_format((int) $gaPrev->sessions) }}</td></tr>
            <tr><th>検索のクリック</th><td>{{ number_format((int) $sc->clicks) }}</td><td>{{ number_format((int) $scPrev->clicks) }}</td></tr>
            <tr><th>検索の表示回数</th><td>{{ number_format((int) $sc->impressions) }}</td><td>{{ number_format((int) $scPrev->impressions) }}</td></tr>
            <tr><th>平均掲載順位</th><td>{{ $sc->position !== null ? round($sc->position, 1) : '-' }}</td><td>{{ $scPrev->position !== null ? round($scPrev->position, 1) : '-' }}</td></tr>
            <tr><th>アフィリエイトのクリック</th><td>{{ number_format((int) $google['outbound']->whereNotNull('program')->sum('clicks')) }}</td><td>{{ number_format((int) $googlePrevious['outbound']->whereNotNull('program')->sum('clicks')) }}</td></tr>
            <tr><th>収益（AdSense）</th><td>{{ $ad->earnings !== null ? number_format($ad->earnings, 2) . ' ' . $ad->currency_code : '-' }}</td><td>{{ $adPrev->earnings !== null ? number_format($adPrev->earnings, 2) . ' ' . ($adPrev->currency_code ?? $ad->currency_code) : '-' }}</td></tr>
        </tbody>
    </table>

    {{-- 押された外部リンク（GA4 の離脱クリック。D-91-07） --}}
    @if ($google['outbound']->isNotEmpty())
        <p style="margin-bottom:0;">押された外部リンク（直近28日。アフィリエイトのリンクが先）：</p>
        <ul style="margin-top:0;">
            @foreach ($google['outbound'] as $link)
                <li style="word-break:break-all;">
                    {{ number_format((int) $link->clicks) }}回：@if ($link->program)<strong>{{ $programNames[$link->program] ?? $link->program }}</strong> @endif
                    @if ($link->material_id && isset($outboundMaterials[$link->material_id]))
                        教材「<a href="{{ route('materials.edit', ['id' => $link->material_id]) }}">{{ $outboundMaterials[$link->material_id] }}</a>」
                    @elseif ($link->program)
                        <span class="text-muted">（教材不明）</span>
                    @endif
                    {{ \App\Support\UrlLink::html($link->link_url) }}
                </li>
            @endforeach
        </ul>
    @endif

    @if ($google['channels']->isNotEmpty())
        <p>流入元：
            @foreach ($google['channels'] as $channel)
                {{ $channel->channel_group }} {{ number_format($channel->views) }}@if (! $loop->last) / @endif
            @endforeach
        </p>
    @endif

    <h3>検索クエリ</h3>
    @php
        $queryTexts = $google['queries']->pluck('query')->map(fn ($q) => mb_strtolower($q))->all();
    @endphp
    @if ($keywords->isNotEmpty())
        <p>
            登録しているキーワードの出現：
            @foreach ($keywords as $keyword)
                @php $found = collect($queryTexts)->contains(fn ($q) => str_contains($q, mb_strtolower($keyword->keyword))); @endphp
                {{ $keyword->keyword }}（{{ $found ? '検索クエリにあり' : 'なし' }}）@if (! $loop->last) / @endif
            @endforeach
        </p>
    @endif
    {{-- 検索クエリの表：共通の表（全○件・見出しでの並べ替え・最初はクリックの多い順（↓）・ページ送り。D-193-02。以前は並べ替えのない表） --}}
    @include('partials.list.sortable-table', [
        'list'    => $queryList,
        'columns' => [['heading' => '検索クエリ', 'key' => 'query'], ['heading' => 'クリック', 'key' => 'clicks'], ['heading' => '表示回数', 'key' => 'impressions'], ['heading' => '平均掲載順位', 'key' => 'position']],
        'row'     => 'articles.partials.query-row',
        'empty'   => 'データがありません。',
    ])

    </section>
    {{-- ページの速さ（PageSpeed Insights。D-78）：携帯・デスクトップの最新の結果・今すぐ測定（測定の記録と合格しなかった項目は、下のパネル。D-194-03・D-194-04） --}}
    <section class="panel">
    <h2>ページの速さ（PageSpeed Insights） @include('partials.tip', ['tip' => "PageSpeed Insights で測った、この記事の表示の速さなどです（定期実行で毎週。下の「今すぐ測定」でも測れます）。\nGoogle は携帯の表示で評価するため、携帯の結果を主に見てください。試しに開いた値は、測るたびに数点ぶれます。"])</h2>
    @if ($pagespeed['mobile'] || $pagespeed['desktop'])
        {{-- 表の上に、4つの区分 × 携帯・デスクトップの点数の円グラフ（D-78-09） --}}
        @include('pagespeed.gauges', ['runs' => ['携帯' => $pagespeed['mobile'], 'デスクトップ' => $pagespeed['desktop']]])
        {{-- 合格しなかった項目は、下の端末ごとのパネルで出す（D-194-04） --}}
        @include('pagespeed.scores', ['runs' => ['携帯' => $pagespeed['mobile'], 'デスクトップ' => $pagespeed['desktop']], 'withoutAudits' => true])
    @else
        <p>まだ測っていません。</p>
    @endif

    <form method="POST" action="{{ route('pagespeed.measure') }}" class="filter-actions">
        @csrf
        @include('partials.selected-blog-field')
        <input type="hidden" name="type" value="{{ $type }}">
        <input type="hidden" name="id" value="{{ $article->id }}">
        <a href="{{ route('pagespeed.index') }}">PageSpeed Insights情報</a>
        <button type="submit" class="btn-secondary">@include('partials.button-icon', ['to' => 'blogos'])今すぐ測定</button>
    </form>
    </section>

    {{-- PageSpeed Insights測定履歴：この記事の測定の記録。共通の一覧パネル（一覧の定義は ArticlePageSpeedRunList。D-194-03。以前は「ページの速さ」パネルの中のたたんだ「測定の記録」の表） --}}
    @include('partials.list.list-panel', [
        'list'    => $pagespeedRunList,
        'title'   => 'PageSpeed Insights測定履歴',
        'dbUrl'   => route('database.blogos-db.index', ['table' => 'pagespeed_runs']),
        'dbTitle' => 'PageSpeed Insightsの測定',
    ])

    {{-- 携帯・デスクトップの合格しなかった項目：端末ごとの最新の結果の共通の表（D-194-04。以前は「ページの速さ」パネルの中のたたんだ列挙） --}}
    @foreach ($auditLists as $auditList)
        <section class="panel">
        <h2>{{ $auditList['label'] }}：合格しなかった項目</h2>
        <p class="text-muted">@if ($auditList['run'])最新の測定（{{ \App\Support\DisplayTime::format($auditList['run']->started_at, 'Y-m-d H:i') }}）の結果です。点数は 0〜100（90 以上で合格）。@else まだ測っていません。@endif</p>
        @include('partials.list.sortable-table', [
            'list'    => $auditList['list'],
            'columns' => [['heading' => '区分', 'key' => 'category'], ['heading' => '項目', 'key' => 'title'], ['heading' => '値', 'key' => 'value'], ['heading' => '点数', 'key' => 'score']],
            'row'     => 'articles.partials.audit-row',
        ])
        </section>
    @endforeach
    {{-- 紹介している教材：共通の一覧パネル（一覧の定義は ArticleMaterialList。D-30・D-193-01。以前は全○件・並べ替えのない表） --}}
    @include('partials.list.list-panel', [
        'list'    => $materialList,
        'title'   => '紹介している教材',
        'dbUrl'   => route('database.blogos-db.index', ['table' => 'article_materials']),
        'dbTitle' => '記事で使っている教材',
        'after'   => 'articles.partials.materials-review',
    ])

    {{-- 記事同士の関係：共通の一覧パネル（一覧の定義は ArticleRelationList。D-08-04・D-193-01）。行ごとの削除のボタンは右端 --}}
    @include('partials.list.list-panel', [
        'list'       => $relationList,
        'title'      => '記事同士の関係',
        'dbUrl'      => route('database.blogos-db.index', ['table' => 'article_relations']),
        'dbTitle'    => '記事同士の関係',
        'rowActions' => ['heading' => '操作', 'view' => 'articles.partials.relation-delete', 'with' => ['type' => $type, 'article' => $article]],
        'after'      => 'articles.partials.relations-add',
    ])

    {{-- 内部リンク（本文から抽出） --}}
    <section class="panel">
    <h2>この記事からのリンク（{{ $outbound->count() }}件）</h2>
    {{-- 列名で、どちらが何かを分かるようにする（以前は「リンクの文字 → リンク先」の1行。D-82-01） --}}
    @php $outboundPage = \App\Support\ListPage::of($outbound, 'out_page')->fragment('links-out'); @endphp
    <a id="links-out"></a>
    @include('partials.history-count', ['paginator' => $outboundPage, 'order' => '本文の順'])
    <div style="overflow-x:auto;">
        {{-- パネルの幅いっぱいで、2つの列を同じ幅にする（D-82-05） --}}
        <table class="data" style="width:100%; table-layout:fixed; overflow-wrap:anywhere;">
            <colgroup><col style="width:50%;"><col style="width:50%;"></colgroup>
            <thead>
                <tr>
                    <th>リンクの文字 @include('partials.tip', ['tip' => 'この記事の本文で、リンクとして表示している文字（アンカーテキスト）です。'])</th>
                    <th>リンク先の記事 @include('partials.tip', ['tip' => "リンクを押すと開く記事です。\nBlogOS に取り込んだ記事の中に見つからない URL は、赤で URL を出します。"])</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($outboundPage as $link)
                    <tr>
                        <td>{{ $link->anchor_text ?: '（テキストなし）' }}</td>
                        <td>
                            @if ($link->targetPost || $link->targetPage)
                                <a href="{{ route('articles.show', ['type' => $link->targetPost ? 'posts' : 'pages', 'id' => ($link->targetPost ?? $link->targetPage)->id]) }}">{{ ($link->targetPost ?? $link->targetPage)->title_raw }}</a>
                            @else
                                <span class="text-error">{{ \App\Support\UrlLink::html($link->target_url) }}（記事が見つかりません）</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="2">ありません。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $outboundPage->links() }}
    </section>

    <section class="panel">
    <h2>この記事へのリンク（{{ $inbound->count() }}件）</h2>
    {{-- 列名で、どちらが何かを分かるようにする（以前は「リンク元の記事（リンクの文字）」の1行。D-82-01） --}}
    @php $inboundPage = \App\Support\ListPage::of($inbound, 'in_page')->fragment('links-in'); @endphp
    <a id="links-in"></a>
    @include('partials.history-count', ['paginator' => $inboundPage, 'order' => 'リンク元の記事の順'])
    <div style="overflow-x:auto;">
        {{-- パネルの幅いっぱいで、2つの列を同じ幅にする（D-82-05） --}}
        <table class="data" style="width:100%; table-layout:fixed; overflow-wrap:anywhere;">
            <colgroup><col style="width:50%;"><col style="width:50%;"></colgroup>
            <thead>
                <tr>
                    <th>リンク元の記事 @include('partials.tip', ['tip' => 'この記事へのリンクを本文に置いている記事です。'])</th>
                    <th>リンクの文字 @include('partials.tip', ['tip' => 'リンク元の記事の本文で、この記事へのリンクとして表示している文字（アンカーテキスト）です。'])</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($inboundPage as $link)
                    @php $source = $link->sourcePost ?? $link->sourcePage; @endphp
                    <tr>
                        <td>
                            @if ($source)
                                <a href="{{ route('articles.show', ['type' => $link->sourcePost ? 'posts' : 'pages', 'id' => $source->id]) }}">{{ $source->title_raw }}</a>
                            @else
                                -
                            @endif
                        </td>
                        <td>{{ $link->anchor_text ?: '（テキストなし）' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="2">ありません（孤立している記事の可能性があります）。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $inboundPage->links() }}
    </section>

    <section class="panel">
    <h2>本文中の画像（{{ $media->count() }}件）</h2>
    {{-- 画像の一覧（画面「画像」）と同じく、画像を並べ、下に情報を出す（以前は URL の一覧。D-82-02）。
         画像は WordPress のサイトから読む。押すと、元の大きさの画像を別のタブで開く --}}
    @if ($media->isEmpty())
        <p>ありません。</p>
    @else
        {{-- パネルの幅を4等分した列に並べ、画像の枠も列の幅に合わせる（パネルが狭いときは2列。D-82-03） --}}
        <div class="media-grid-wrap"><div class="media-grid">
            @foreach ($media as $item)
                <div class="bordered media-grid-item">
                    <a href="{{ $item->source_url }}" target="_blank" rel="noopener">
                        <img src="{{ $item->source_url }}" alt="{{ $item->media?->alt_text }}" class="bg-subtle media-grid-image" loading="lazy">
                    </a>
                    <div style="font-size:13px; word-break:break-all;">
                        @if ($item->media)
                            {{-- 取り込んだメディアの詳細（DB確認画面）へ --}}
                            <a href="{{ route('database.blogos-db.show', ['table' => 'media', 'id' => $item->media->id]) }}">{{ $item->media->title_raw ?: basename(parse_url($item->source_url, PHP_URL_PATH) ?: $item->source_url) }}</a><br>
                            @if ($item->media->width && $item->media->height){{ $item->media->width }}×{{ $item->media->height }} / @endif{{ $item->media->mime_type }}
                            {{-- メディアライブラリの代替テキスト（本文の img の alt とは違うことがある） --}}
                            <br><span class="text-muted">メディアの代替テキスト：{{ filled($item->media->alt_text) ? $item->media->alt_text : 'なし' }}</span>
                        @else
                            {{ basename(parse_url($item->source_url, PHP_URL_PATH) ?: $item->source_url) }}<br>
                            <span class="text-muted">メディアが見つかりません（外部の画像など）</span>
                        @endif
                    </div>
                </div>
            @endforeach
        </div></div>
    @endif

    </section>

    {{-- 反映記録：この記事の WordPress への反映の記録。共通の一覧パネル（一覧の定義は ArticlePushOperationList。D-189-02。以前は列挙） --}}
    @include('partials.list.list-panel', [
        'list'    => $operations,
        'title'   => '反映記録',
        'dbUrl'   => route('database.blogos-db.index', ['table' => 'wordpress_push_operations']),
        'dbTitle' => 'WordPressへの反映記録',
    ])

    {{-- 共通の削除のポップアップ（D-125-01）。ironman のパネルは切り抜き（clip-path）があり、中に置くと画面全体に出せないため、パネルの外に置く --}}
    @if (! $article->wordpress_deleted_at)
        @include('partials.delete-modal', [
            'id'           => 'article-delete-modal',
            'title'        => ($isPost ? '投稿' : '固定ページ') . ' #' . $article->wordpress_id,
            'rows'         => ($isPost ? ['カテゴリ' => $article->categories->map(fn ($category) => $category->pathName())->all()] : [])
                + ['タイトル' => $article->title_raw],
            'note'         => 'WordPressから完全に削除します。ゴミ箱には残らず、元に戻せません。BlogOSの管理情報・評価・履歴は残ります。',
            'notices'      => $activeDraft ? ["作業中の編集案（#{$activeDraft->id}）は、削除すると自動で破棄になります。"] : [],
            'action'       => route('articles.delete', ['type' => $type, 'id' => $article->id]),
            'confirmValue' => $article->wordpress_id,
            // 開いた時点の記事の版。操作の直前に、WordPress側で変更されていないかを確かめる
            'hidden'       => ['base_modified' => $article->wordpress_modified_gmt?->format('Y-m-d H:i:s')],
        ])
    @endif

@endsection
