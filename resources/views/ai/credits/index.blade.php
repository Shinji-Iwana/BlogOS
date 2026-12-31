{{--
    AIの費用と残高（全ブログ共通。D-31-04）：OpenAI の残高の見込み、API実行の料金表の値下がり（確認待ち。以前は画面「AIの設定」。D-189-03）、OpenAI の画面と比べるための日ごとの記録、登録の記録
    メニューの「設定 → OpenAI」から開く（D-189-04。以前はメニューの「AI」）
    残高・課金の登録は、「残高の見込み」パネルの題名の行の編集のアイコン（OpenAIの画面で見た残高）と新規のアイコン（課金額）で開くポップアップ（ai/credits/modals。D-62・D-181。以前はメニューの「設定 → OpenAI」から開いた）
--}}

@extends('layouts.app')

@section('content')

    <h1>AIの費用と残高（OpenAI）</h1>

    <p>
        <a href="{{ route('ai.prices.index') }}">OpenAI API料金表情報</a>
        / <a href="{{ route('ai.generations.index') }}">AI実行履歴</a>
    </p>

    @include('partials.flash')
    @include('partials.ai-credit-notice')

    <p class="text-muted">
        OpenAI の API は前払い（チャージした残高から引かれる）です。BlogOS は OpenAI の残高を直接取得できないため、
        OpenAI の画面で見た残高と、課金した額を登録し（「残高の見込み」パネルの右上の編集のアイコンで
        「<a href="{{ route('ai.credits.index') }}" data-modal-open="credit-balance-modal">OpenAIの画面で見た残高</a>」、新規のアイコンで
        「<a href="{{ route('ai.credits.index') }}" data-modal-open="credit-purchase-modal">課金額</a>」）、その後のAPI実行の費用の目安を引いて、残高を見込みます。
        見込みが <span class="num-unit">$</span>{{ number_format($status['warning'], 2) }} 以下になったら画面で知らせ、足りなくなる見込みならAPI実行を止めます（<span class="num-unit">$</span>{{ number_format($status['reserve'], 2) }} は、見込みのずれに備えて残します）。
    </p>

    <section class="panel">
    {{-- 題名の行の右端：新規（＋。課金額のポップアップ）・編集（鉛筆。OpenAIの画面で見た残高のポップアップ）の順（BLOGOS_UI 2-5。D-181） --}}
    @include('partials.panel-title', ['title' => '残高の見込み', 'createModal' => 'credit-purchase-modal', 'editModal' => 'credit-balance-modal'])
    @if ($status['base'] === null)
        <p>まだ残高が登録されていません。右上の編集のアイコン（「<a href="{{ route('ai.credits.index') }}" data-modal-open="credit-balance-modal">OpenAIの画面で見た残高</a>」）から登録してください。</p>
    @else
        <table class="data">
            <tr><th>最後に登録した残高</th><td><span class="num-unit">$</span>{{ number_format($status['base']->amount, 2) }}（{{ \App\Support\DisplayTime::format($status['base']->occurred_at) }}）</td></tr>
            <tr><th>その後の課金</th><td>+ <span class="num-unit">$</span>{{ number_format($status['purchases'], 2) }}</td></tr>
            <tr><th>その後のAPI実行の費用の目安</th><td>− <span class="num-unit">$</span>{{ number_format($status['spent'], 4) }}</td></tr>
            <tr><th>残高の見込み</th><td><strong><span class="num-unit">$</span>{{ number_format($status['balance'], 2) }}</strong></td></tr>
        </table>
        @if ($status['days_since_check'] >= $reconcileDays)
            <p class="text-warn">最後に残高を登録してから{{ $status['days_since_check'] }}日たちました。OpenAI の画面の残高と比べて、ずれていないか確認してください（ずれていたら、実際の残高を登録すると見込みが直ります）。</p>
        @endif
    @endif
    <p class="text-muted">
        今月（日本時間）のAPI実行の費用の目安：<span class="num-unit">$</span>{{ number_format($spent, 2) }}
        @if ($budget !== null)（月の支出の上限 <span class="num-unit">$</span>{{ number_format($budget, 2) }}。.env の BLOGOS_AI_MONTHLY_BUDGET_USD）@else（月の支出の上限は設けていません）@endif
    </p>
    </section>

    {{-- API実行の料金表の値下がり（確認待ち。全ブログ共通。D-31-03）。料金表は画面「OpenAI API料金表情報」に分けた（D-63-28）。以前は画面「AIの設定」（D-189-03） --}}
    <section class="panel">
    <h2 id="prices">API実行の料金表の値下がり（確認待ち）</h2>
    <p class="text-muted">
        料金表は、メニューの「情報 → <a href="{{ route('ai.prices.index') }}">OpenAI API料金表情報</a>」、変更の記録は「履歴 → <a href="{{ route('ai.prices.history') }}">OpenAI API料金表との同期履歴</a>」にあります。
    </p>

    @if ($latestPriceCheck && ! $latestPriceCheck->succeeded())
        <div class="text-error">
            <p><strong>{{ \App\Support\DisplayTime::format($latestPriceCheck->created_at) }} の照合で、読み取れなかった料金があります。</strong>今の料金表のまま計算しています。公式のページの形が変わった可能性があるため、料金を確認してください。</p>
            <ul>@foreach ((array) $latestPriceCheck->messages as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    @if ($pendingPrices->isNotEmpty())
        <p class="text-warn"><strong>値下がり（確認待ち）：{{ $pendingPrices->total() }}件</strong></p>
        <p class="text-muted">公式のページで値下がりを確かめてから、反映してください（ページの読み違いで料金が安くなると、使いすぎを止められなくなるため、自動では反映しません）。</p>
        @include('partials.list.count', ['total' => $pendingPrices->total()])
        <div class="list-table-scroll" data-list-scroll>
        <table class="data list-table" style="width:100%;">
            <thead><tr><th>項目</th><th>今の料金表</th><th>公式のページ</th><th>見つけた日時</th><th></th></tr></thead>
            <tbody>
                @foreach ($pendingPrices as $change)
                    <tr>
                        <td>{{ \App\Services\Ai\AiPriceCheckService::label($change->price_key, $change->field) }}</td>
                        <td>{{ $change->old_value }}</td>
                        <td>{{ $change->new_value }}</td>
                        <td>{{ \App\Support\DisplayTime::format($change->created_at) }}</td>
                        <td style="white-space:nowrap;">
                            <form method="POST" action="{{ route('ai.prices.apply', ['id' => $change->id]) }}" style="display:inline;">
                                @csrf
                                @include('partials.selected-blog-field')
                                <button type="submit">@include('partials.button-icon', ['to' => 'blogos'])反映する</button>
                            </form>
                            <form method="POST" action="{{ route('ai.prices.reject', ['id' => $change->id]) }}" style="display:inline;">
                                @csrf
                                @include('partials.selected-blog-field')
                                <button class="btn-secondary" type="submit">@include('partials.button-icon', ['to' => 'blogos'])反映しない</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
        {{ $pendingPrices->links('partials.list.pager') }}
    @else
        <p>確認待ちはありません。</p>
    @endif
    </section>

    {{-- 処理ごとの内訳（何の処理に、どれだけのトークンと費用がかかったか。D-66） --}}
    @php $purposeTotal = array_sum(array_column($byPurpose, 'cost')); @endphp
    <section class="panel">
    <h2>処理ごとの内訳</h2>
    <p class="text-muted">
        品質診断・記事改修などの処理ごと・使ったモデルごとに、API実行の回数・トークン数・費用の目安を、費用の多い順に出します（音声の操作を含みます）。
        きっかけの「自動」は、定期実行（記事の再評価・教材情報の同期など）と、その続きの処理（診断の後の改修など）です。
    </p>
    <p>
        期間：
        @foreach ([7, 30, 90] as $option)
            @if ($option === $days)<strong>直近{{ $option }}日</strong>@else<a href="{{ route('ai.credits.index', ['days' => $option]) }}">直近{{ $option }}日</a>@endif
        @endforeach
    </p>
    <table class="data">
        <thead><tr><th>処理</th><th>きっかけ</th><th>モデル</th><th>Requests</th><th>Input tokens</th><th>うちキャッシュ済み</th><th>Output tokens</th><th>Web Searches</th><th>費用の目安</th><th>1回あたり</th><th>割合</th></tr></thead>
        <tbody>
            @forelse ($byPurpose as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    <td>{{ $row['trigger'] }}</td>
                    <td>{{ $row['model'] }}</td>
                    <td class="cell-num">{{ number_format($row['requests']) }}</td>
                    <td class="cell-num">{{ number_format($row['input_tokens']) }}</td>
                    <td class="cell-num">{{ number_format($row['cached_input_tokens']) }}</td>
                    <td class="cell-num">{{ number_format($row['output_tokens']) }}</td>
                    <td class="cell-num">{{ $row['web_search_calls'] !== null ? number_format($row['web_search_calls']) : '-' }}</td>
                    <td class="cell-num"><span class="num-unit">$</span>{{ number_format($row['cost'], 4) }}</td>
                    <td class="cell-num"><span class="num-unit">$</span>{{ number_format($row['requests'] > 0 ? $row['cost'] / $row['requests'] : 0, 4) }}</td>
                    <td class="cell-num">{{ $purposeTotal > 0 ? number_format($row['cost'] / $purposeTotal * 100, 1) : '0.0' }}%</td>
                </tr>
            @empty
                <tr><td colspan="11">この期間のAPI実行はありません。</td></tr>
            @endforelse
            @if ($byPurpose !== [])
                <tr>
                    <th colspan="3">合計</th>
                    <td class="cell-num">{{ number_format(array_sum(array_column($byPurpose, 'requests'))) }}</td>
                    <td class="cell-num">{{ number_format(array_sum(array_column($byPurpose, 'input_tokens'))) }}</td>
                    <td class="cell-num">{{ number_format(array_sum(array_column($byPurpose, 'cached_input_tokens'))) }}</td>
                    <td class="cell-num">{{ number_format(array_sum(array_column($byPurpose, 'output_tokens'))) }}</td>
                    <td class="cell-num">{{ number_format(array_sum(array_map(fn ($row) => (int) $row['web_search_calls'], $byPurpose))) }}</td>
                    <td class="cell-num"><span class="num-unit">$</span>{{ number_format($purposeTotal, 4) }}</td>
                    <td></td>
                    <td class="cell-num">100%</td>
                </tr>
            @endif
        </tbody>
    </table>
    <p class="text-muted">
        音声の操作の方式 A は、聞き取りと返事の声の費用（話した時間から見積もる）も、費用の目安に含めます（トークン数は、判断の文章の AI の分だけ）。
        方式 B・C（リアルタイム会話）は、会話の音声と文章のトークンの費用に、会話の欄に出す文字起こし（{{ config('blogos.voice.realtime.transcription_model') }}。話した時間から見積もる）の費用を足しています。モデルの欄は「文字起こし・会話」のモデルです。
    </p>
    </section>

    <section class="panel">
    <h2>OpenAI の画面と比べる</h2>
    <p class="text-muted">
        見込みと実際の残高が大きく違うときは、OpenAI の Usage の画面（日付・モデルごとの Requests・Input tokens・Web Searches）と、下の表を比べてください。
        OpenAI の画面の日付は UTC のため、下の表も UTC の日付で集計しています。接続の確認（<code>php artisan ai:check</code>）は、BlogOS の記録に含まれません（1回1セント未満）。
        トークン数が同じで金額が違う場合は料金表の違い、トークン数から違う場合は記録の漏れが考えられます。
    </p>
    <p>
        期間：
        @foreach ([7, 30, 90] as $option)
            @if ($option === $days)<strong>直近{{ $option }}日</strong>@else<a href="{{ route('ai.credits.index', ['days' => $option]) }}">直近{{ $option }}日</a>@endif
        @endforeach
    </p>
    @include('partials.list.count', ['total' => $usagePage->total()])
    <div class="list-table-scroll" data-list-scroll>
        <table class="data list-table" style="width:100%;">
            <thead><tr><th>日付（UTC）</th><th>モデル</th><th>Requests</th><th>Input tokens</th><th>うちキャッシュ済み</th><th>Output tokens</th><th>Web Searches</th><th>費用の目安</th></tr></thead>
            <tbody>
                @forelse ($usagePage as $row)
                    <tr>
                        <td>{{ $row->day }}</td>
                        <td>{{ $row->model }}</td>
                        <td class="cell-num">{{ number_format($row->requests) }}</td>
                        <td class="cell-num">{{ number_format($row->input_tokens) }}</td>
                        <td class="cell-num">{{ number_format($row->cached_input_tokens) }}</td>
                        <td class="cell-num">{{ number_format($row->output_tokens) }}</td>
                        <td class="cell-num">{{ number_format($row->web_search_calls) }}</td>
                        <td class="cell-num"><span class="num-unit">$</span>{{ number_format($row->cost, 4) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8">この期間のAPI実行はありません。</td></tr>
                @endforelse
                @if ($usage->isNotEmpty())
                    <tr>
                        <th colspan="2">合計</th>
                        <td class="cell-num">{{ number_format($usage->sum('requests')) }}</td>
                        <td class="cell-num">{{ number_format($usage->sum('input_tokens')) }}</td>
                        <td class="cell-num">{{ number_format($usage->sum('cached_input_tokens')) }}</td>
                        <td class="cell-num">{{ number_format($usage->sum('output_tokens')) }}</td>
                        <td class="cell-num">{{ number_format($usage->sum('web_search_calls')) }}</td>
                        <td class="cell-num"><span class="num-unit">$</span>{{ number_format($usage->sum('cost'), 4) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>
    </div>
    {{ $usagePage->links('partials.list.pager') }}
    @include('partials.list.fit-script')
    </section>

    {{-- 登録の記録：共通の一覧パネル（全○件・見出しで並べ替え（最初は日時の新しい順で、見出しに ↓）・15行でスクロール・ページ送り・DB と表示項目のアイコン。
         パネルの題名から「（新しい順）」を外した（見出しの ↓ で分かるため）。行ごとの「削除」は右端。D-182-01・D-182-02） --}}
    @include('partials.list.list-panel', [
        'list'       => $history,
        'title'      => '登録の記録',
        'dbUrl'      => route('database.blogos-db.index', ['table' => 'ai_credit_entries']),
        'dbTitle'    => 'AIのクレジットの記録一覧',
        'rowActions' => ['heading' => '操作', 'view' => 'ai.credits.partials.entry-actions'],
    ])

@endsection
