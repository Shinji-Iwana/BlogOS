{{--
    記事の詳細（業務画面）。記事の内容（DB）、管理情報・キーワード・関係、内部リンク、反映記録
--}}

@extends('layouts.app')

@section('content')

    <h1>{{ $article->title_raw ?: '（タイトルなし）' }}</h1>

    <p>
        {{-- 上のリンクは、一覧の名前（D-159-03）。DB の値と変更履歴は、「詳細」パネルの DB のアイコンから開く（D-159-03） --}}
        <a href="{{ route('articles.index', ['type' => $type]) }}">{{ $isPost ? '投稿一覧' : '固定ページ一覧' }}</a>
        @if ($article->link)
            / <a href="{{ $article->link }}" target="_blank" rel="noopener noreferrer">WordPressで見る</a>
        @endif
    </p>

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
    <section class="panel">
    <h2>品質評価</h2>
    @php
        $targetKey = ($isPost ? 'posts:' : 'pages:') . $article->id;
        $confirmed = $evaluations->firstWhere('is_confirmed', true);
    @endphp
    <p>
        人が確定した最新の評価：
        @if ($confirmed)
            <a href="{{ route('evaluations.show', ['id' => $confirmed->id]) }}"><strong>{{ number_format($confirmed->score, 1) }}点</strong></a>
            / {{ \App\Services\Quality\ScoreCalculator::verdict($confirmed->score, $confirmed->required_conditions_passed) }}
            （{{ \App\Support\DisplayTime::format($confirmed->confirmed_at, 'Y-m-d') }}）
        @else
            なし
        @endif
    </p>
    <p>
        <a href="{{ route('ai.generations.create', ['mode' => 'quality_diagnosis', 'target' => $targetKey]) }}">AIで品質診断する</a>
        / <a href="{{ route('evaluations.create', ['target' => $targetKey]) }}">人が評価する</a>
        / <a href="{{ route('ai.generations.create', ['mode' => 'revision', 'target' => $targetKey]) }}">AIで改修案を作る</a>
        / <a href="{{ route('ai.generations.create', ['mode' => 'seo_analysis', 'target' => $targetKey]) }}">AIでSEO分析する</a>
        / <a href="{{ route('ai.generations.create', ['mode' => 'management_suggestion', 'target' => $targetKey]) }}">AIで管理情報の案を作る</a>
    </p>
    @if ($evaluations->isNotEmpty())
        @php $evaluationsPage = \App\Support\ListPage::of($evaluations, 'evaluation_page')->fragment('evaluations'); @endphp
        <a id="evaluations"></a>
        @include('partials.history-count', ['paginator' => $evaluationsPage])
        <table class="data">
            <thead><tr><th>#</th><th>日時</th><th>主体</th><th>対象</th><th>点数</th><th>必須条件</th><th>確定</th></tr></thead>
            <tbody>
                @foreach ($evaluationsPage as $evaluation)
                    <tr>
                        <td><a href="{{ route('evaluations.show', ['id' => $evaluation->id]) }}">{{ $evaluation->id }}</a></td>
                        <td>{{ \App\Support\DisplayTime::format($evaluation->created_at, 'Y-m-d H:i') }}</td>
                        <td>{{ $evaluation->evaluator_type->label() }}</td>
                        <td>{{ $evaluation->article_draft_id ? '編集案 #' . $evaluation->article_draft_id : '記事' }}</td>
                        <td>{{ $evaluation->score !== null ? number_format($evaluation->score, 1) : '-' }}</td>
                        <td>{{ match ($evaluation->required_conditions_passed) { true => '○', false => '×', default => '未確定' } }}</td>
                        <td>{{ $evaluation->is_confirmed ? '確定' : '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        {{ $evaluationsPage->links() }}
    @endif
    @if ($generations->isNotEmpty())
        <p>AI実行記録：
            @foreach ($generations as $generation)
                <a href="{{ route('ai.generations.show', ['id' => $generation->id]) }}">#{{ $generation->id }} {{ $generation->purpose->label() }}（{{ $generation->status->label() }}）</a>@if (! $loop->last) / @endif
            @endforeach
        </p>
    @endif

    {{-- Googleの指標（保存済みのデータ。D-21-02〜D-21-04） --}}
    </section>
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
    @php $queries = $google['queries']; @endphp
    @php $queriesPage = \App\Support\ListPage::of($queries, 'query_page')->fragment('queries'); @endphp
    <a id="queries"></a>
    @include('partials.history-count', ['paginator' => $queriesPage, 'order' => 'クリックの多い順'])
    <div style="overflow-x:auto;">
        <table class="data">
            <thead><tr><th>検索クエリ</th><th>クリック</th><th>表示回数</th><th>平均掲載順位</th></tr></thead>
            <tbody>
                @forelse ($queriesPage as $query)
                    <tr>
                        <td>{{ $query->query }}</td>
                        <td>{{ number_format($query->clicks) }}</td>
                        <td>{{ number_format($query->impressions) }}</td>
                        <td>{{ $query->position !== null ? round($query->position, 1) : '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4">データがありません。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $queriesPage->links() }}

    {{-- 管理情報（D-08-02） --}}
    </section>
    {{-- ページの速さ（PageSpeed Insights。D-78）：携帯・デスクトップの最新の結果・合格しなかった項目・測定の記録・今すぐ測定 --}}
    <section class="panel">
    <h2>ページの速さ（PageSpeed Insights） @include('partials.tip', ['tip' => "PageSpeed Insights で測った、この記事の表示の速さなどです（定期実行で毎週。下の「今すぐ測定」でも測れます）。\nGoogle は携帯の表示で評価するため、携帯の結果を主に見てください。試しに開いた値は、測るたびに数点ぶれます。"])</h2>
    @if ($pagespeed['mobile'] || $pagespeed['desktop'])
        {{-- 表の上に、4つの区分 × 携帯・デスクトップの点数の円グラフ（D-78-09） --}}
        @include('pagespeed.gauges', ['runs' => ['携帯' => $pagespeed['mobile'], 'デスクトップ' => $pagespeed['desktop']]])
        @include('pagespeed.scores', ['runs' => ['携帯' => $pagespeed['mobile'], 'デスクトップ' => $pagespeed['desktop']]])
    @else
        <p>まだ測っていません。</p>
    @endif

    @if ($pagespeedHistory->isNotEmpty())
        <details @if (request()->filled('pagespeed_page')) open @endif>
            <summary>測定の記録（{{ number_format($pagespeedHistory->count()) }}件）</summary>
            @php $pagespeedHistoryPage = \App\Support\ListPage::of($pagespeedHistory, 'pagespeed_page')->fragment('pagespeed-history'); @endphp
            <a id="pagespeed-history"></a>
            @include('partials.history-count', ['paginator' => $pagespeedHistoryPage])
            <div style="overflow-x:auto;">
                <table class="data">
                    <thead><tr><th>日時</th><th>端末</th><th>結果</th><th>パフォーマンス</th><th>ユーザー補助</th><th>おすすめの方法</th><th>SEO</th></tr></thead>
                    <tbody>
                        @foreach ($pagespeedHistoryPage as $run)
                            <tr>
                                <td style="white-space:nowrap;">{{ \App\Support\DisplayTime::format($run->started_at) }}</td>
                                <td>{{ $run->strategyLabel() }}</td>
                                <td>{{ $run->statusLabel() }}</td>
                                <td>{{ $run->performance_score }}</td>
                                <td>{{ $run->accessibility_score }}</td>
                                <td>{{ $run->best_practices_score }}</td>
                                <td>{{ $run->seo_score }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $pagespeedHistoryPage->links() }}
        </details>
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
    <section class="panel">
    <h2>管理情報</h2>
    <form method="POST" action="{{ route('articles.management.update', ['type' => $type, 'id' => $article->id]) }}">
        @csrf
        @method('PUT')
        @include('partials.selected-blog-field')

        <p>
            記事種類：
            @if ($articleTypes['types'] !== [])
                <select name="article_type">
                    <option value="">（未設定）</option>
                    @foreach ($articleTypes['types'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('article_type', $management?->article_type) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            @else
                <input type="text" name="article_type" value="{{ old('article_type', $management?->article_type) }}" maxlength="50">
            @endif

            細分類：
            @if ($articleTypes['subtypes'] !== [])
                <select name="article_subtype">
                    <option value="">（なし）</option>
                    @foreach ($articleTypes['subtypes'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('article_subtype', $management?->article_subtype) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            @else
                <input type="text" name="article_subtype" value="{{ old('article_subtype', $management?->article_subtype) }}" maxlength="50">
            @endif

            作業状態：
            <select name="work_status">
                @foreach ($workStatuses as $workStatus)
                    <option value="{{ $workStatus->value }}" @selected(old('work_status', $management?->work_status?->value ?? 'not_started') === $workStatus->value)>{{ $workStatus->label() }}</option>
                @endforeach
            </select>
        </p>
        <p>
            <label>主の検索意図<br><textarea name="main_search_intent" rows="2" style="width:100%; max-width:700px;">{{ old('main_search_intent', $management?->main_search_intent) }}</textarea></label>
        </p>
        <p>
            <label>副の検索意図（1行に1つ）<br><textarea name="sub_search_intents" rows="3" style="width:100%; max-width:700px;">{{ old('sub_search_intents', implode("\n", $management?->sub_search_intents ?? [])) }}</textarea></label>
        </p>
        <p>
            <label>対象のバージョン（任意。例：JavaScript ES2022、Laravel 11）<br><input type="text" name="target_versions" value="{{ old('target_versions', $management?->target_versions) }}" maxlength="1000" style="width:100%; max-width:700px;"></label><br>
            <span class="text-muted">記事が扱う言語・フレームワーク・試験などのバージョン。教材のバージョンと比べて、紹介する教材を判断するのに使います。</span>
        </p>
        <p>
            <label>メインキーワード<br><input type="text" name="main_keyword" value="{{ old('main_keyword', $keywords->firstWhere('keyword_type', \App\Enums\KeywordType::Main)?->keyword) }}" maxlength="191" style="width:100%; max-width:400px;"></label>
        </p>
        <p>
            <label>サブキーワード（1行に1つ）<br><textarea name="sub_keywords" rows="3" style="width:100%; max-width:700px;">{{ old('sub_keywords', $keywords->where('keyword_type', \App\Enums\KeywordType::Sub)->pluck('keyword')->implode("\n")) }}</textarea></label>
        </p>
        <p>
            <label>メモ<br><textarea name="memo" rows="3" style="width:100%; max-width:700px;">{{ old('memo', $management?->memo) }}</textarea></label>
        </p>
        <button type="submit">@include('partials.button-icon', ['to' => 'blogos'])管理情報を保存する</button>
    </form>

    {{-- 記事で使っている教材（D-30） --}}
    </section>
    <section class="panel">
    <h2>紹介している教材（{{ $articleMaterials->count() }}件）</h2>
    @if ($articleMaterials->isEmpty())
        <p>本文に、登録済みの教材のリンクはありません。</p>
    @else
        {{-- 種類・教材・記録の元・見直しを列に分けた表（以前は「書籍：○○」の1行ずつ。D-82-04） --}}
        @php $articleMaterialsPage = \App\Support\ListPage::of($articleMaterials, 'material_page')->fragment('materials'); @endphp
        <a id="materials"></a>
        @include('partials.history-count', ['paginator' => $articleMaterialsPage, 'order' => '本文の順'])
        <div style="overflow-x:auto;">
            <table class="data">
                <thead>
                    <tr>
                        <th>種類</th>
                        <th>教材</th>
                        <th>記録の元 @include('partials.tip', ['tip' => "本文から検出：本文の中のリンクから、登録済みの教材を見つけたもの。\n人が登録：人がこの記事の教材として登録したもの。"])</th>
                        <th>見直し @include('partials.tip', ['tip' => '教材の情報や記事が、最後に見直した後に変わった場合に、見直しが要る理由を出します。'])</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($articleMaterialsPage as $record)
                        <tr>
                            <td style="white-space:nowrap;">{{ $record->material->kind->label() }}</td>
                            <td><a href="{{ route('materials.edit', ['id' => $record->material_id]) }}">{{ $record->material->name }}</a></td>
                            <td style="white-space:nowrap;">{{ $record->source?->label() ?? '-' }}</td>
                            <td>@if ($reason = $record->reviewReason())<span class="text-warn">{{ $reason }}</span>@else - @endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $articleMaterialsPage->links() }}
    @endif
    <p>
        @if ($materialReview)
            最新の見直し：{{ \App\Support\DisplayTime::format($materialReview->created_at) }}（{{ $materialReview->status->value === 'pending' ? '確認待ち' : '確認済み' }}）
            / <a href="{{ route('materials.reviews.index') }}">記事の教材の見直し</a>
        @else
            <a href="{{ route('materials.reviews.index') }}">記事の教材の見直し</a>
        @endif
    </p>
    <form method="POST" action="{{ route('materials.reviews.run') }}">
        @csrf
        @include('partials.selected-blog-field')
        <input type="hidden" name="target" value="{{ $type }}:{{ $article->id }}">
        AIで教材を見直す：
        <label><input type="radio" name="execution_method" value="manual" checked> 手動実行</label>
        <label><input type="radio" name="execution_method" value="api"> API実行（標準のモデル・料金がかかります）</label>
        <button type="submit" class="btn-secondary">@include('partials.button-icon', ['to' => 'blogos'])見直す</button>
    </form>

    {{-- 記事同士の関係（D-08-04） --}}
    </section>
    <section class="panel">
    <h2>記事同士の関係</h2>
    @php $relationsPage = \App\Support\ListPage::of($relations, 'relation_page')->fragment('relations'); @endphp
    <a id="relations"></a>
    @include('partials.history-count', ['paginator' => $relationsPage, 'order' => '関係・並び順の順'])
    <table class="data">
        <thead><tr><th>関係</th><th>記事</th><th>並び順</th><th>本文からのリンク</th><th></th></tr></thead>
        <tbody>
            @php
                $linkedPostIds = $outbound->pluck('target_post_id')->filter()->all();
                $linkedPageIds = $outbound->pluck('target_page_id')->filter()->all();
            @endphp
            @forelse ($relationsPage as $relation)
                @php $related = $relation->relatedPost ?? $relation->relatedPage; @endphp
                <tr>
                    <td>{{ $relation->relation_type->label() }}</td>
                    <td>
                        @if ($related)
                            <a href="{{ route('articles.show', ['type' => $relation->relatedPost ? 'posts' : 'pages', 'id' => $related->id]) }}">{{ $related->title_raw ?: '（タイトルなし）' }}</a>
                        @endif
                    </td>
                    <td>{{ $relation->sort_order }}</td>
                    <td>
                        {{-- 設計上の関係と実際の内部リンクを比べ、リンク漏れを見つける（DATABASE 9-4） --}}
                        @if (in_array($relation->related_post_id, $linkedPostIds, true) || in_array($relation->related_page_id, $linkedPageIds, true))
                            あり
                        @else
                            <strong class="text-error">なし</strong>
                        @endif
                    </td>
                    <td>
                        <form method="POST" action="{{ route('articles.relations.destroy', ['type' => $type, 'id' => $article->id, 'relationId' => $relation->id]) }}" style="display:inline;">
                            @csrf
                            @method('DELETE')
                            @include('partials.selected-blog-field')
                            <button type="submit">@include('partials.button-icon', ['to' => 'blogos'])削除</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">登録されていません。</td></tr>
            @endforelse
        </tbody>
    </table>
    {{ $relationsPage->links() }}

    <form method="GET" action="{{ route('articles.show', ['type' => $type, 'id' => $article->id]) }}" style="margin-top:8px;">
        関係を追加する記事を探す：
        <select name="related_type">
            <option value="posts" @selected($relatedType === 'posts')>投稿</option>
            <option value="pages" @selected($relatedType === 'pages')>固定ページ</option>
        </select>
        <input type="text" name="related_q" value="{{ $relatedQuery }}" placeholder="タイトル・スラッグ">
        <button type="submit" class="btn-secondary">探す</button>
    </form>

    @if ($relatedQuery !== '')
        @forelse ($candidates as $candidate)
            <form method="POST" action="{{ route('articles.relations.store', ['type' => $type, 'id' => $article->id]) }}" style="margin:4px 0;">
                @csrf
                @include('partials.selected-blog-field')
                <input type="hidden" name="related_type" value="{{ $relatedType }}">
                <input type="hidden" name="related_id" value="{{ $candidate->id }}">
                {{ $candidate->title_raw ?: '（タイトルなし）' }}（{{ $candidate->status }}）
                <select name="relation_type">
                    @foreach ($relationTypes as $relationType)
                        <option value="{{ $relationType->value }}">{{ $relationType->label() }}</option>
                    @endforeach
                </select>
                <input type="number" name="sort_order" value="0" min="0" style="width:60px;">
                <button type="submit" class="btn-secondary">@include('partials.button-icon', ['to' => 'blogos'])追加</button>
            </form>
        @empty
            <p>見つかりませんでした。</p>
        @endforelse
    @endif

    {{-- 内部リンク（本文から抽出） --}}
    </section>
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

    {{-- 古い画像（/wp-content/img/）の移し替え（D-90）。古い画像がある記事だけに出す --}}
    </section>
    @if ($legacyImages !== [] && ! $article->wordpress_deleted_at)
    <section class="panel" id="legacy-images">
    <h2>古い画像の移し替え（{{ count($legacyImages) }}件） @include('partials.tip', ['tip' => "本文で使っている、メディアライブラリにない古い画像（/wp-content/img/…）です。\n1. 取り込む：サイトから読み込み、BlogOS の画像にします。\n2. 名前・alt・ファイル名を入れて、確認済みにします。\n3. WordPress のメディアに登録します（人の承認）。\n4. 置き換える：公開中の記事の URL だけを置き換えて反映し、作業中の編集案の URL も置き換えます。\n5. 古い画像の削除の画面で、どこにも使われなくなったファイルを消すコマンドを出します（SSH で人が実行）。"])</h2>
    @php $legacyImagesPage = \App\Support\ListPage::of($legacyImages, 'legacy_page')->fragment('legacy-images'); @endphp
    @include('partials.history-count', ['paginator' => $legacyImagesPage, 'order' => '本文の順'])
    <div style="overflow-x:auto;">
        <table class="data">
            <thead><tr><th>画像</th><th>古いファイル</th><th>状態と入力</th></tr></thead>
            <tbody>
                @foreach ($legacyImagesPage as $row)
                    <tr>
                        <td style="width:140px;">
                            <a href="{{ $row['url'] }}" target="_blank" rel="noopener"><img src="{{ $row['url'] }}" alt="" loading="lazy" style="max-width:120px; max-height:90px;"></a>
                        </td>
                        <td style="word-break:break-all;">
                            {{ $row['path'] }}
                            @if ($row['others'] !== [])
                                <br><span class="text-muted">ほかに使っている記事：
                                    @foreach ($row['others'] as $other)
                                        <a href="{{ route('articles.show', ['type' => $other instanceof \App\Models\Post ? 'posts' : 'pages', 'id' => $other->id]) }}#legacy-images">{{ $other->title_raw ?: '（タイトルなし）' }}</a>@if (! $loop->last)、@endif
                                    @endforeach
                                </span>
                            @endif
                        </td>
                        <td>
                            @if (! $row['image'])
                                未取り込み
                                <form method="POST" action="{{ route('articles.legacy-images.import', ['type' => $type, 'id' => $article->id]) }}" style="display:inline;">
                                    @csrf
                                    @include('partials.selected-blog-field')
                                    <input type="hidden" name="path" value="{{ $row['path'] }}">
                                    <button type="submit" class="btn-secondary">@include('partials.button-icon', ['to' => 'blogos'])取り込む</button>
                                </form>
                            @elseif ($row['image']->media)
                                <span class="text-ok">WordPress に登録済み</span>：<a href="{{ $row['image']->media->source_url }}" target="_blank" rel="noopener">{{ basename((string) parse_url($row['image']->media->source_url, PHP_URL_PATH)) }}</a>
                                <br><span class="text-muted">alt：{{ $row['image']->alt }}</span>
                            @else
                                {{ $row['image']->status->label() }}（<a href="{{ route('images.show', ['id' => $row['image']->id]) }}">画像 #{{ $row['image']->id }}</a>）
                                <form method="POST" action="{{ route('articles.legacy-images.update', ['type' => $type, 'id' => $article->id, 'imageId' => $row['image']->id]) }}">
                                    @csrf
                                    @method('PUT')
                                    @include('partials.selected-blog-field')
                                    <select name="kind">
                                        @foreach ([\App\Enums\ImageKind::Screenshot, \App\Enums\ImageKind::Illustration, \App\Enums\ImageKind::Diagram] as $kind)
                                            <option value="{{ $kind->value }}" @selected($row['image']->kind === $kind)>{{ $kind->label() }}</option>
                                        @endforeach
                                    </select>
                                    <input type="text" name="title" value="{{ $row['image']->title }}" placeholder="名前（何の画像か）" required maxlength="255" style="width:100%;">
                                    <input type="text" name="alt" value="{{ $row['image']->alt }}" placeholder="alt（画像の代わりの文章）" required maxlength="1000" style="width:100%;">
                                    <input type="text" name="filename" value="{{ $row['image']->filename }}" placeholder="ファイル名（英小文字・数字・ハイフン。例：excel-vlookup-result）" required maxlength="100" style="width:100%;">
                                    <button type="submit" class="btn-secondary">@include('partials.button-icon', ['to' => 'blogos'])保存して確認済みにする</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $legacyImagesPage->links() }}

    <p>
        @if (collect($legacyImages)->contains(fn ($row) => ! $row['image']))
            <form method="POST" action="{{ route('articles.legacy-images.import', ['type' => $type, 'id' => $article->id]) }}" style="display:inline;">
                @csrf
                @include('partials.selected-blog-field')
                <button type="submit" class="btn-secondary">@include('partials.button-icon', ['to' => 'blogos'])まとめて取り込む（{{ collect($legacyImages)->filter(fn ($row) => ! $row['image'])->count() }}件）</button>
            </form>
        @endif
        @if (collect($legacyImages)->contains(fn ($row) => $row['image'] && ! $row['image']->media && $row['image']->status === \App\Enums\ImageStatus::Ready))
            <form method="POST" action="{{ route('articles.legacy-images.upload', ['type' => $type, 'id' => $article->id]) }}" style="display:inline;">
                @csrf
                @include('partials.selected-blog-field')
                <button type="submit">@include('partials.button-icon', ['to' => 'wordpress'])確認済みの画像を WordPress に登録する（{{ collect($legacyImages)->filter(fn ($row) => $row['image'] && ! $row['image']->media && $row['image']->status === \App\Enums\ImageStatus::Ready)->count() }}件）</button>
            </form>
        @endif
        @if (collect($legacyImages)->contains(fn ($row) => $row['image']?->media))
            <a href="{{ route('articles.legacy-images.confirm', ['type' => $type, 'id' => $article->id]) }}">登録済みの画像で置き換える（{{ collect($legacyImages)->filter(fn ($row) => $row['image']?->media)->count() }}件）</a>
        @endif
        / <a href="{{ route('images.legacy') }}">古い画像の削除と、古い画像が残っている記事</a>
    </p>
    </section>
    @endif

    {{-- 反映記録 --}}
    <section class="panel">
    <h2>反映記録</h2>
    <ul>
        @forelse ($operations as $operation)
            <li>
                <a href="{{ route('push-operations.show', ['id' => $operation->id]) }}">#{{ $operation->id }}</a>
                {{ $operation->operation->label() }} / {{ $operation->state->label() }} / {{ \App\Support\DisplayTime::format($operation->created_at) }}（{{ $operation->approver?->name ?? '-' }}）
            </li>
        @empty
            <li>ありません。</li>
        @endforelse
    </ul>

    {{-- 管理情報の変更履歴 --}}
    </section>
    <section class="panel">
    <h2>管理情報の変更履歴</h2>
    @php $historiesPage = \App\Support\ListPage::of($histories, 'history_page')->fragment('history'); @endphp
    <a id="history"></a>
    @include('partials.history-count', ['paginator' => $historiesPage])
    <div style="overflow-x:auto;">
        <table class="data">
            {{-- 列の並び：変わった日時（更新日に当たる）は右端（D-139-01） --}}
            <thead><tr><th>項目</th><th>変更前</th><th>変更後</th><th>日時</th></tr></thead>
            <tbody>
                @forelse ($historiesPage as $history)
                    <tr>
                        <td>{{ $history->field }}</td>
                        <td>{{ (string) \App\Support\DisplayTime::value($history->field, $history->old_value) }}</td>
                        <td>{{ (string) \App\Support\DisplayTime::value($history->field, $history->new_value) }}</td>
                        <td>{{ \App\Support\DisplayTime::format($history->changed_at) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4">ありません。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $historiesPage->links() }}
    </section>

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
