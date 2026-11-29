{{--
    取り込んだWordPressのデータ：WordPress由来のテーブルの一覧（WordPress の処理。URL は /wordpress/records/{table}。D-136-01）。WordPress側で削除済みのものも含めて表示する
--}}

@extends('layouts.app')

@section('content')

    <h1>{{ $definition['label'] }}（{{ $table }}）</h1>

    <p><a href="{{ route('wordpress.records.tables') }}">データの一覧に戻る</a></p>

    {{-- 絞り込みの条件（WordPress API情報の画面と同じ形。ページ内のパネルの題名は日本語だけ（英字の札を付けない。D-117-01）） --}}
    <section class="panel">
    <h2>条件</h2>
    {{-- どの行を出しているかの補足（BlogOS の DB の全テーブルの一覧と同じ。D-80-06） --}}
    <p class="text-muted">選択中のブログ（{{ $blog->display_name }}）の行を出します（WordPress側で削除済みの行も含みます）。</p>
    <form method="GET" action="{{ route('wordpress.records.index', ['table' => $table]) }}">
        <input type="text" name="q" value="{{ $keyword }}" placeholder="{{ implode('・', $definition['search']) }}で絞り込み">
        <button class="btn-secondary" type="submit">絞り込む</button>
    </form>
    </section>

    {{-- レコードの一覧（1ページ最大50件。並びは、id の降順＝新しい順。D-80） --}}
    <section class="panel">
    <h2>レコード</h2>
    @include('partials.history-count', ['paginator' => $records, 'order' => 'id降順'])

    <div style="overflow-x:auto;">
        <table class="data">
            <thead>
                <tr>
                    {{-- 列の並び：左端に id・名前、右端に作成日・更新日・同期日（D-139-01）。「WordPress側で削除」は右端の日時の前 --}}
                    <th>id</th>
                    @foreach ($columns as $column)
                        <th>{{ $column }}</th>
                    @endforeach
                    <th>WordPress側で削除</th>
                    @foreach ($rightColumns as $column)
                        <th>{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($records as $record)
                    <tr>
                        <td><a href="{{ route('wordpress.records.show', ['table' => $table, 'id' => $record->id]) }}">{{ $record->id }}</a></td>
                        @foreach ($columns as $column)
                            {{-- URL の値は、別のタブで開くリンク（D-113-01） --}}
                            <td>{{ \App\Support\UrlLink::html($column === 'slug' ? \App\Support\Slug::display($record->getRawOriginal($column)) : $record->getRawOriginal($column), 80) }}</td>
                        @endforeach
                        <td>
                            @if ($record->wordpress_deleted_at)
                                <strong class="text-error">{{ \App\Support\DisplayTime::format($record->wordpress_deleted_at) }}</strong>
                            @endif
                        </td>
                        @foreach ($rightColumns as $column)
                            <td>{{ $record->getRawOriginal($column) }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($definition['columns']) + 2 }}">ありません。</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $records->links() }}
    </section>

@endsection
