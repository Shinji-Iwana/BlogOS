{{--
    BlogOS の DB のテーブルの一覧（DB確認画面。取り込んだ WordPress のデータの一覧と同じ形。D-80）。
    長い文章・JSON の列は、詳細だけで出す。秘密の値は「****（説明）」と出す
--}}

@extends('layouts.app')

@section('content')

    <h1>@include('partials.db-title-icon', ['to' => \App\Support\ButtonIcon::BLOGOS]){{ $label ? "{$label}（{$table}）" : $table }}</h1>

    {{-- どのテーブルの一覧も、XServer情報の DB の一覧から開くため、上のリンク「XServer情報へ」を出す（WordPress の DB のテーブルの画面と同じ文言。D-131-02）。取り込んだ WordPress のデータの11テーブルも、XServer情報からこの一覧を開く（D-97-03・D-131-01） --}}
    <p><a href="{{ route('server.index') }}">XServer情報へ</a></p>

    {{-- 絞り込みの条件（取り込んだ WordPress のデータの一覧と同じ形。ページ内のパネルの題名は日本語だけ（英字の札を付けない。D-117-01）） --}}
    {{-- 絞り込んでいる条件（選択中のブログ・関連のパネルからの column=value・カテゴリ一覧からの branch・文字）は、一覧のパネルの一番上の「絞り込み条件」の表に出し、条件ごとの「解除」で外す（D-146-01・D-147-01） --}}
    <section class="panel">
    @include('partials.panel-title', ['title' => '条件'])
    {{-- ブログで絞らない一覧は、どの行を出しているかを補足する（D-80-06） --}}
    @if ($filterColumn === null && ! $scoped)
        @if (\App\Support\DatabaseTables::hasColumn($table, 'blog_id'))
            <p class="text-muted">ブログの情報のテーブルのため、選択中のブログによらず、全てのブログの行を出します。</p>
        @else
            <p class="text-muted">ブログの列（blog_id）を持たないテーブルのため、選択中のブログによらず、全ての行を出します。</p>
        @endif
    @endif
    @if ($searchColumns !== [])
        <form method="GET" action="{{ route('database.blogos-db.index', ['table' => $table]) }}">
            @if ($filterColumn !== null)
                <input type="hidden" name="column" value="{{ $filterColumn }}">
                <input type="hidden" name="value" value="{{ $filterValue }}">
            @endif
            @if ($branch !== null)
                <input type="hidden" name="branch" value="{{ $branch }}">
            @endif
            <input type="text" name="q" value="{{ $keyword }}" placeholder="{{ implode(' / ', $searchColumns) }}で絞り込み">
            <button class="btn-secondary" type="submit">絞り込む</button>
        </form>
    @else
        <p class="text-muted">文字で絞り込める列はありません。</p>
    @endif
    </section>

    {{-- 一覧（1ページ最大50件。並びは、主キーの降順＝新しい順。カテゴリは、カテゴリ一覧と同じ親子の順。D-147-02）。題名は「一覧」（以前は「レコード」。D-146-02）。一番上に「絞り込み条件」の表（D-146-01） --}}
    <section class="panel">
    @include('partials.panel-title', ['title' => '一覧'])
    @include('partials.filter-conditions', ['conditions' => $conditions])
    @include('partials.history-count', ['paginator' => $records, 'order' => $treeColumn ? '親子の順' : ($primaryKey ? $primaryKey . '降順' : null)])

    <div style="overflow-x:auto;">
        <table class="data">
            <thead>
                <tr>
                    @foreach ($columns as $column)
                        <th>{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($records as $record)
                    <tr>
                        @foreach ($columns as $column)
                            @php
                                $value = \App\Support\DatabaseTables::display($table, $column, $record->{$column});
                                $shown = \Illuminate\Support\Str::limit((string) $value, 80);
                            @endphp
                            {{-- 主キーは、詳細へのリンク。URL の値は、別のタブで開くリンク（D-113-01）。
                                 親子の順に並べたときは、名前の列を深さで字下げし、子には「└」を付ける（カテゴリ一覧と同じ形。D-147-02） --}}
                            @php
                                $depth = $treeColumn === $column ? ($depths[$record->{$primaryKey}] ?? 0) : 0;
                                $branchMark = $depth > 0 ? '<span class="text-muted">└ </span>' : '';
                            @endphp
                            <td @if ($treeColumn === $column) style="padding-left:{{ 4 + $depth * 20 }}px;" @endif>{!! $branchMark !!}@if ($column === $primaryKey)<a href="{{ \App\Support\DatabaseTables::recordUrl($table, $record->{$column}) }}">{{ $shown }}</a>@else{{ \App\Support\UrlLink::html($value, 80) }}@endif</td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ max(1, count($columns)) }}">ありません。</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $records->links() }}
    </section>

@endsection
