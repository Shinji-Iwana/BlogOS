{{--
    アクティビティログ（D-77。メニューの「履歴 → アクティビティログ」）

    BlogOS に残っている作業の記録の日時を、新しい順に並べる（App\Services\Activity\ActivityLogService）。
    出すのは、選択中のブログの作業と、ブログに関係のない BlogOS の作業（定期実行・ログイン・OpenAI など）。
    始めと終わりがある作業は、開始と終了を別の行にする。
    ほかの一覧の画面と同じ「条件」パネル＋「一覧」パネルの形（D-166-03。以前は「取得条件」「表示条件」「作業の記録」の3つのパネル。D-77-09）。
    ・条件：期間（日本時間の日付。初めは直近7日間）と種類。「検索」で送る。種類の候補は、同じ期間に記録がある種類だけ（選んで0件にならないように。
      期間を変えて、選んでいた種類の記録がなくなったときは「（指定なし）」に戻す。D-77-08・D-194-06）
    ・一覧：検索条件（期間・種類）→ 全○件 → 表 → 「全○件を表示」とページ送り（共通の一覧パネル partials/list/list-panel と同じ見た目）。
      いくつものテーブルの記録をまとめて出すため、表示項目の設定（歯車）と DB のアイコンは置かない
--}}

@extends('layouts.app')

@section('content')

    <h1>アクティビティログ @include('partials.tip', ['tip' => "BlogOS に残っている作業の記録（同期・定期実行・AI の実行・編集案・反映など）の日時を、新しい順に並べます。\n始めと終わりがある作業は、開始と終了を別の行に出します。\n記録を残していない操作（テーマの切替・設定の保存など）、削除した記録、古い記録の削除で消えた記録は出ません。\n更新の日時だけを持つ記録（教材など）は、最後の1回だけを出します。\n選択中のブログの作業と、ブログに関係のない BlogOS の作業（定期実行・ログイン・OpenAI など）を出します。"])</h1>

    {{-- 条件（共通の条件パネル partials/list/filter-panel と同じ見た目） --}}
    <section class="panel list-filter-panel" id="activities-filter">
        @include('partials.panel-title', ['title' => '条件'])
        <form method="GET" action="{{ route('activities.index') }}">
            <div class="list-filter-grid">
                <div class="list-filter-field is-wide">
                    <span class="list-filter-label">期間 @include('partials.tip', ['tip' => '日本時間の日付です。初めは、今日を含めた直近7日間です。'])</span>
                    <div class="list-range">
                        <input type="date" name="from" value="{{ $filters['from'] }}" aria-label="期間（から）">
                        <span>〜</span>
                        <input type="date" name="to" value="{{ $filters['to'] }}" aria-label="期間（まで）">
                    </div>
                </div>
                <div class="list-filter-field">
                    <label>
                        <span class="list-filter-label">種類 @include('partials.tip', ['tip' => '候補は、期間の中に記録がある種類だけです。期間を変えて、選んでいた種類の記録がなくなったときは「（指定なし）」に戻します。'])</span>
                        <select name="kind">
                            <option value="">（指定なし）</option>
                            @foreach ($kinds as $kind => $kindLabel)
                                <option value="{{ $kind }}" @selected($filters['kind'] === $kind)>{{ $kindLabel }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </div>
            <div class="list-filter-actions"><button type="submit" class="btn-secondary">検索</button></div>
        </form>
    </section>

    {{-- 一覧（共通の一覧パネル partials/list/list-panel と同じ見た目。DB・設定のアイコンはなし） --}}
    <section class="panel list-panel" id="activities-panel">
        @include('partials.panel-title', ['title' => '一覧'])
        <p class="list-conditions-title">検索条件</p>
        <table class="data detail-table list-conditions">
            <tr><th>期間</th><td>{{ \App\Support\DisplayTime::dateRange($filters['from'], $filters['to']) }}（日本時間）</td></tr>
            {{-- 種類は、指定したときだけ出す（D-194-06） --}}
            @if (isset(\App\Services\Activity\ActivityLogService::KINDS[$filters['kind']]))
                <tr><th>種類</th><td>{{ \App\Services\Activity\ActivityLogService::KINDS[$filters['kind']] }}</td></tr>
            @endif
        </table>
        @include('partials.list.count', ['total' => $activities->total()])
        <div class="list-table-scroll" data-list-scroll>
            <table class="data list-table" style="width:100%;">
                <thead>
                    <tr><th>日時</th><th>種類</th><th>内容</th></tr>
                </thead>
                <tbody>
                    @forelse ($activities as $activity)
                        <tr>
                            <td data-label="日時" style="white-space:nowrap;">{{ \App\Support\DisplayTime::format($activity->at) }}</td>
                            <td data-label="種類" style="white-space:nowrap;">{{ $activity->kind_label }}</td>
                            <td data-label="内容">
                                {{ $activity->text }}
                                @if ($activity->url)
                                    <br><a href="{{ $activity->url }}">詳しく見る</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3">ありません。</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $activities->links('partials.list.pager') }}
    </section>
    {{-- 15行を超える分を表の中でスクロールする動き（共通の一覧パネルと同じ。表示項目のポップアップがないため、ここで読み込む） --}}
    @once
        <script src="{{ asset('js/list-settings.js') }}?v={{ @filemtime(public_path('js/list-settings.js')) }}" defer></script>
    @endonce

@endsection
