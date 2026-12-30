{{--
    BlogOS の DB のテーブルの1レコード（DB確認画面。取り込んだ WordPress のデータの詳細と同じ形。D-80）。
    詳細（全ての列。外部キーの列は、値の横に「（リンク）」）・関連（このレコードを指しているテーブルと件数。あれば。変更履歴のテーブルは除く）・履歴（変更履歴のテーブルがあれば。パネルの題名は「履歴」。以前は「変更履歴」。D-184-02）を出す。
    秘密の値は「****（説明）」と出す
--}}

@extends('layouts.app')

@section('content')

    <h1>@include('partials.db-title-icon', ['to' => \App\Support\ButtonIcon::BLOGOS]){{ $label ? "{$label}（{$table}）" : $table }}#{{ $record->{$primaryKey} }}</h1>

    {{-- 上のリンクは「（テーブルの日本語名）一覧」（日本語名がなければテーブル名。D-132-03。末尾の「へ」は外した。D-159-04） --}}
    <p><a href="{{ route('database.blogos-db.index', ['table' => $table]) }}">{{ $label ?? $table }}一覧</a></p>

    @php
        // つながる先のリンクを「 / 」でつなぐ（D-132-02）（「（」「）」の内側に空白が入らないよう、1つの文字列にする。文字は e() で書き換えてから出す）
        $relationLinks = fn (array $items) => collect($items)->map(fn ($item) => $item['url'] ? '<a href="' . e($item['url']) . '">' . e($item['text']) . '</a>' : e($item['text']))->implode(' / ');
    @endphp

    {{-- ページ内のパネルの題名は日本語だけ（英字の札を付けない。D-117-01） --}}
    <section class="panel">
    <h2>詳細</h2>
    <div style="overflow-x:auto;">
        <table class="data">
            <tbody>
                @foreach ((array) $record as $column => $value)
                    @php
                        $shown = \App\Support\DatabaseTables::display($table, $column, $value);
                    @endphp
                    <tr>
                        {{-- 項目名と「?」は折り返さない（列の幅は、項目名に合わせる） --}}
                        <th style="vertical-align:top; white-space:nowrap; width:1%;">
                            {{ $column }}
                            {{-- 何を保持する列かの説明（App\Support\DatabaseColumns） --}}
                            @if ($columnNote = \App\Support\DatabaseColumns::describe($table, $column))
                                @include('partials.tip', ['tip' => $columnNote])
                            @endif
                        </th>
                        <td>
                            @if (is_string($shown) && mb_strlen($shown) > 300)
                                <details>
                                    <summary>{{ \Illuminate\Support\Str::limit($shown, 100) }}</summary>
                                    <pre style="white-space:pre-wrap; word-break:break-all;">{{ $shown }}</pre>
                                </details>
                            @else
                                {{ \App\Support\UrlLink::html($shown) }}
                            @endif
                            {{-- つながる先：値の横に「（リンク）」で出す。値が空なら出さない。
                                 つながる先がなく、説明に「値：意味」で書いた決まった値なら、値の横に「（日本語の名前）」を出す（リンクなし。D-133-02） --}}
                            @if (! empty($links[$column]))
                                （{!! $relationLinks($links[$column]) !!}）
                            @elseif (($valueLabel = \App\Support\ValueLabels::label(\App\Support\DatabaseColumns::describe($table, $column), $value)) !== null)
                                （{{ $valueLabel }}）
                            @endif
                            {{-- URL 用の文字（%E3… の形）の値（スラッグ・URL など）は、下に「（読める形：…）」を出す（D-140-01） --}}
                            @if (($readable = \App\Support\Slug::readable($shown)) !== null)
                                <br><span class="text-muted">（読める形：{{ $readable }}）</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    </section>

    {{-- 関連：このレコードを指しているほかのテーブルの行（1件以上のものだけ）。件数から、その行に絞った一覧を開く --}}
    @if ($references !== [])
        <section class="panel">
        <h2>関連 @include('partials.tip', ['tip' => 'このレコードを指している、ほかのテーブルの行の数です。件数を押すと、その行に絞った一覧を開きます。'])</h2>
        <table class="data">
            <thead><tr><th>テーブル</th><th>列</th><th>件数</th></tr></thead>
            <tbody>
                @foreach ($references as $reference)
                    <tr>
                        <td>{{ $reference['label'] ? "{$reference['label']}（{$reference['table']}）" : $reference['table'] }}</td>
                        <td>{{ $reference['column'] }}</td>
                        <td class="cell-num"><a href="{{ $reference['url'] }}">{{ number_format($reference['count']) }}</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </section>
    @endif

    {{-- 履歴：日時・変更の元・項目の行だけを出し、押すと、その履歴の全ての項目を開く（変更履歴の詳細と同じ。取り込んだ WordPress のデータの詳細と同じ形）。
         題名の右端の DB のアイコンは、このレコードに絞った変更履歴一覧を開く（D-134-02） --}}
    @if ($histories !== null)
        <section class="panel">
        @include('partials.panel-title', ['title' => '履歴', 'dbUrl' => $historyListUrl, 'dbTitle' => '変更履歴一覧'])
        {{-- 履歴は表ではなく、押して開く行の並びのため、高さは決めない（D-216-01） --}}
        @include('partials.list.count', ['total' => $histories->total()])

        @forelse ($histories as $history)
            <details class="record-history">
                {{-- 題名の項目は「 / 」でつなぐ（D-114-01）。変更の元は日本語の名前（「?」の説明の「値：意味」から。名前がなければ値。D-134-03） --}}
                <summary>{{ \App\Support\DisplayTime::format($history->changed_at) }} / {{ \App\Support\ValueLabels::label(\App\Support\DatabaseColumns::describe($historyTable, 'source'), $history->source) ?? $history->source }} / {{ $history->field }}</summary>
                <div style="overflow-x:auto;">
                    <table class="data">
                        <tbody>
                            @foreach ((array) $history as $column => $value)
                                @php
                                    // 変更前・変更後は、変わった項目の名前で、秘密の値を隠し、日時を日本時間にする。そのほか（changed_at など）は、列の名前で
                                    $shown = in_array($column, ['old_value', 'new_value'], true)
                                        ? \App\Support\DatabaseTables::display($table, (string) $history->field, $value)
                                        : \App\Support\DatabaseTables::display($historyTable, $column, $value);
                                @endphp
                                <tr>
                                    <th style="vertical-align:top; white-space:nowrap; width:1%;">
                                        {{ $column }}
                                        @if ($historyNote = \App\Support\DatabaseColumns::describe($historyTable, $column))
                                            @include('partials.tip', ['tip' => $historyNote])
                                        @endif
                                    </th>
                                    <td>
                                        @if (is_string($shown) && mb_strlen($shown) > 300)
                                            <details>
                                                <summary>{{ \Illuminate\Support\Str::limit($shown, 100) }}</summary>
                                                <pre style="white-space:pre-wrap; word-break:break-all;">{{ $shown }}</pre>
                                            </details>
                                        @else
                                            {{ \App\Support\UrlLink::html($shown) }}
                                        @endif
                                        {{-- 決まった値の「（日本語の名前）」（D-133-02）：変更前・変更後は、変わった項目の説明から。そのほかは、履歴の列の説明から --}}
                                        @if (! empty($historyLinks[$history->id][$column]))
                                            （{!! $relationLinks($historyLinks[$history->id][$column]) !!}）
                                        @elseif (($valueLabel = \App\Support\ValueLabels::label(in_array($column, ['old_value', 'new_value'], true) ? \App\Support\DatabaseColumns::describe($table, (string) $history->field) : \App\Support\DatabaseColumns::describe($historyTable, $column), $value)) !== null)
                                            （{{ $valueLabel }}）
                                        @endif
                                        {{-- URL 用の文字（%E3… の形）の値（スラッグ・URL など）は、下に「（読める形：…）」を出す（D-140-01） --}}
                                        @if (($readable = \App\Support\Slug::readable($shown)) !== null)
                                            <br><span class="text-muted">（読める形：{{ $readable }}）</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @empty
            <p>履歴はありません。</p>
        @endforelse

        {{ $histories->links('partials.list.pager') }}
        </section>
    @endif

@endsection
