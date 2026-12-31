{{--
    WordPress情報：WordPress 本体・プラグイン・テーマの更新（D-38。メニューの「情報 → WordPress情報」。D-63-11）
--}}

@extends('layouts.app')

@section('content')

    <h1>WordPress情報 @include('partials.tip', ['tip' => "選択中のブログの WordPress 本体・プラグイン・テーマのバージョンを、WordPress.org の最新のバージョンと比べます（毎日、定期実行で自動で確認します。すぐ確認するときは、メニューの「設定 → 定期実行」の「WordPressの更新確認」の「即時実行」）。\n更新は BlogOS からは行いません。WordPress の管理画面の「更新」で行ってください（更新の前に、バックアップがあることを確認してください）。"])</h1>

    <p><a href="{{ $adminUrl }}" target="_blank" rel="noopener noreferrer">WordPress の更新の画面を開く</a></p>

    @include('partials.flash')

    {{-- 最後の確認：定期実行・即時実行の記録（なければ、確認した日時） --}}
    @include('partials.history-last', ['label' => '最後の確認', 'at' => $latestRun?->started_at ?? $checkedAt, 'result' => $latestRun?->statusLabel() ?? ($checkedAt ? '成功' : null)])

    {{-- 本体・プラグイン・テーマを、それぞれのパネルに分ける。
         表は、共通の一覧パネルと同じ見た目（全○件 → 15行でスクロールする表 → 全○件中 a〜b件を表示とページ送り）。見出しで並べ替え、最初は名前の順（D-177-01） --}}
    @foreach (\App\Models\WordPressComponent::TYPE_LABELS as $type => $typeLabel)
    <section class="panel">
    {{-- ページ内のパネルの題名は日本語だけ（英字の札を付けない。D-117-01） --}}
    <h2>{{ $typeLabel }}</h2>
    @include('partials.list.sortable-table', [
        'list'    => $componentLists[$type],
        'columns' => [['heading' => '名前', 'key' => 'name'], $type === 'core' ? ['heading' => '状態', 'key' => 'status'] : ['heading' => '有効 / 無効', 'key' => 'status', 'class' => 'list-col-toggle'], ['heading' => 'インストール中', 'key' => 'installed'], ['heading' => '最新', 'key' => 'latest'], ['heading' => '必要な PHP', 'key' => 'php'], ['heading' => 'お知らせ']],
        'row'     => 'wordpress-updates.partials.component-row',
        'empty'   => $components->isEmpty() ? 'まだ確認していません。' : 'ありません。',
    ])
    </section>
    @endforeach

    {{-- API：選択中のブログの WordPress API を、その場で呼んで確かめる画面（API確認画面）の入口。
         以前の画面「WordPress API情報」（メニューの「情報 → WordPress API情報」）の中身を、一番下のこのパネルに移した（D-176-01）。
         表は、ほかのパネルと同じ見た目。最初は決まった並び（見出し「名前」に ↑。D-177-01） --}}
    <section class="panel" id="api">
    <h2>API</h2>
    {{-- 対象のブログは、2列の表（項目名と値）で出す（D-179-01。以前は「対象のブログ：…」の文） --}}
    <table class="data">
        <tbody>
            <tr><th>対象のブログ</th><td>{{ $blog->display_name }}（{{ \App\Support\UrlLink::html($blog->home) }}）</td></tr>
        </tbody>
    </table>
    @include('partials.list.sortable-table', [
        'list'    => $apiList,
        'columns' => [['heading' => '名前', 'key' => 'name'], ['heading' => 'パス', 'key' => 'path']],
        'row'     => 'wordpress-updates.partials.endpoint-row',
    ])
    </section>

@endsection
