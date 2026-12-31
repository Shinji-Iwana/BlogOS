{{--
    XServer情報の DB の欄（BlogOS の DB と、WordPress の DB で共通。D-71）。
    上から、2列の表（サイトの URL（WordPress の DB だけ）・データベース（名前と版）・使用率・データと索引・ブログごとの内訳）→ テーブルごとの件数と容量の表（D-178-01）。
    テーブルの表は、共通の一覧パネルと同じ見た目（全○件 → 15行でスクロールする表 → 全○件を表示とページ送り。見出しで並べ替え、最初は容量の大きい順。D-177-01・D-178-01）。
    列は「テーブル」「件数」「容量（データと索引）」（以前の BlogOS の DB の「うちWordPress側で削除済み」とブログごとの件数／容量の列はなくした。D-178-01）。
    $wordpressTables（BlogOS の DB だけで渡す）があれば、取り込んだ WordPress のデータのテーブルを、名前（テーブル名）のリンクで出す（D-71-07。リンクは BlogOS の DB のテーブルの一覧。D-131-01）。
    BlogOS の DB のほかのテーブルも「日本語名（テーブル名）」で出し、全テーブルの一覧へつなぐ（D-80）。
    $wordpressDb（WordPress の DB で渡す）があれば、テーブルを WordPress の DB の一覧へつなぐ（本体のテーブルは「日本語名（テーブル名）」。D-81）
    $siteUrl・$siteNote（任意。WordPress の DB で渡す）があれば、2列の表の先頭に「サイトの URL」を出す。
    $breakdown（BlogOS の DB だけで渡す。定期実行で計算した最新の結果）があれば、2列の表にブログごとの内訳を出す（容量は見積もり。D-71-08・09）。$blogosDb は BlogOS の DB の欄か（まだ計算していなければ、そう出す）
--}}
@php
    $wordpressTables ??= [];
    $wordpressDb ??= false;
    $breakdown ??= null;
    $blogosDb ??= false;
    $siteUrl ??= null;
    $siteNote ??= null;
    $wp = $wordpressDb ? app(\App\Support\WordPressDatabaseTables::class) : null;
    // テーブルの表。この欄は BlogOS の DB と WordPress の DB で何回か出すため、DB ごとに表の名前（URL の引数・位置）を分ける（D-98-01）
    $tableListName = 'tables_' . preg_replace('/\W/', '_', $database['name']);
    $tableList = new \App\Support\SortableList($database['tables'], $tableListName, [
        'name'  => 'name',
        'rows'  => 'rows',
        'bytes' => 'bytes',
    ], ['bytes', 'desc']);
@endphp
<table class="data">
    <tbody>
        @if ($siteUrl)
            <tr><th>サイトの URL</th><td>{{ \App\Support\UrlLink::html($siteUrl) }}{{ $siteNote }}</td></tr>
        @endif
        <tr><th>データベース</th><td>{{ $database['name'] }}（{{ $database['version'] }}）</td></tr>
        <tr>
            <th>使用率 @include('partials.tip', ['tip' => "データと索引の合計を上限で割って計算します（XServer のサーバーパネル（データベース → MySQL設定）の値とほぼ同じです）。\n上限は MySQL から読み取れないため、サーバーパネルの値（" . (config('blogos.server.db_capacity_mb') ?: '-') . " MB）を設定に入れています。\n記録を削除しても、MySQL の管理情報の容量はすぐには小さくならないことがあります。"])</th>
            <td>
                @if ($database['usage_ratio'] !== null)
                    {{-- 値と単位の間に空白を入れず、単位は小さく（D-217-02） --}}
                    <strong>{{ \App\Support\NumUnit::html(number_format($database['usage_ratio'] * 100, 1) . '%') }}</strong>（{{ \App\Support\NumUnit::html(number_format($database['total_bytes'] / 1024 ** 2, 1) . 'MB / 上限 ' . number_format($database['capacity_bytes'] / 1024 ** 2) . 'MB') }}）
                @else
                    上限を設定していない（設定の BLOGOS_DB_CAPACITY_MB）
                @endif
            </td>
        </tr>
        <tr><th>データと索引</th><td>{{ $size($database['total_bytes']) }}</td></tr>
        {{-- ブログごとの内訳（BlogOS の DB だけ。容量は見積もり。D-71-08）。定期実行で計算した最新の結果で、割合はその計算の時点の全体・上限で出す（D-71-09） --}}
        @if ($breakdown)
            @php
                $measurement = $breakdown['measurement'];
            @endphp
            <tr>
                <th>
                    ブログごとの内訳
                    @include('partials.tip', ['tip' => "全体の「データと索引」のうち、ブログごとの分の目安です。\nMySQL はテーブル単位でしか容量を持たないため、テーブルの容量を、行のデータの長さの割合でブログに分けて見積もっています（索引などの分も、同じ割合で分けています）。\nどのブログの行かは blog_id で決め、blog_id のないテーブルは親のテーブル（例：AIの一括処理の対象 → AIの一括処理）でたどります。\nどのブログにも属さない行（利用者・キュー・料金表など）と、行のないテーブルの容量（MySQL が最低限とる分）は「共通」に入れています。\n計算が重いため、画面を開いたときには計算せず、その日の定期実行が全て終わった後に計算した結果を出しています（今すぐ計算するには、メニューの「設定 → 定期実行」の「DBの使用量の計算」の「即時実行」）。"])
                </th>
                <td>
                    {{ \App\Support\DisplayTime::format($measurement->measured_at, 'Y-m-d H:i') }} 時点（全体 {{ $size((int) $measurement->total_bytes) }} / 計算にかかった時間 {{ number_format($measurement->duration_ms / 1000, 1) }}秒 / <a href="{{ route('database.blogos-db.show', ['table' => 'database_usage_measurements', 'id' => $measurement->id]) }}">計算の記録</a>）
                </td>
            </tr>
            @foreach ($breakdown['buckets'] as $bucket)
                @php
                    $bytes = $breakdown['totals'][$bucket['key']]['bytes'];
                @endphp
                <tr>
                    <th>うち {{ $bucket['label'] }}</th>
                    <td>
                        {{ $size($bytes) }}
                        （{{ \App\Support\NumUnit::html(($measurement->capacity_bytes ? '使用率 ' . number_format($bytes / $measurement->capacity_bytes * 100, 1) . '% / ' : '') . '全体の ' . ($measurement->total_bytes > 0 ? number_format($bytes / $measurement->total_bytes * 100, 1) : '0.0') . '%') }}）
                    </td>
                </tr>
            @endforeach
        @elseif ($blogosDb)
            <tr>
                <th>ブログごとの内訳</th>
                <td class="text-muted">まだ計算していません（その日の定期実行が全て終わった後に計算します。今すぐ計算するには、メニューの「設定 → 定期実行」の「DBの使用量の計算」の「即時実行」）。</td>
            </tr>
        @endif
    </tbody>
</table>
{{-- テーブルごとの件数と容量（以前は閉じた欄の中。D-178-01） --}}
@include('partials.list.sortable-table', [
    'list'    => $tableList,
    'columns' => [['heading' => 'テーブル', 'key' => 'name'], ['heading' => '件数', 'key' => 'rows'], ['heading' => '容量（データと索引）', 'key' => 'bytes']],
    'row'     => 'server.partials.table-row',
    'rowWith' => ['database' => $database, 'wordpressTables' => $wordpressTables, 'wp' => $wp, 'size' => $size],
])
