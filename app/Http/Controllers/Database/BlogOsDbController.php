<?php

namespace App\Http\Controllers\Database;

use App\Http\Controllers\Controller;
use App\Support\DatabaseTables;
use App\Support\ListPage;
use App\Support\ListSettings\Definitions\BlogosDbList;
use App\Support\ListSettings\ListTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * BlogOS の DB の全テーブルの一覧・詳細（DB確認画面。XServer情報の「テーブルごとの件数と容量」から開く。D-80）。
 * URL は /database/blogos-db/…。名前（BlogOsDbController・views/database/blogos-db・database.blogos-db.*）は、WordPress の DB の画面（WordPressDbController）とそろえる（D-137-01。以前は TableRecordController）。
 *
 * 取り込んだ WordPress のデータの11テーブルと同じ形（一覧：条件・一覧（以前は「レコード」。D-146-02）。詳細：詳細・関連・履歴（D-184-02））で、どのテーブルも出す。
 * 閲覧だけで、変更はしない。blog_id があるテーブルは、選択中のブログと、どのブログにも属さない行を出す（ブログの情報のテーブルは全て出す）。
 */
class BlogOsDbController extends Controller
{
    /**
     * 一覧：条件パネル・一覧パネルは、表示項目の設定で決める（テーブルごと。D-153。docs/BLOGOS_UI.md 3-9）。
     * 行の絞り方（選択中のブログ・関連のパネルからの column=value・branch）と並びは、BlogosDbList が決める
     */
    public function index(Request $request, string $table)
    {
        abort_unless(DatabaseTables::exists($table), 404);

        return view('database.blogos-db.index', [
            'table' => $table,
            'label' => DatabaseTables::label($table),
            'list'  => new ListTable(new BlogosDbList($table), $request),
        ]);
    }

    public function show(string $table, string $id)
    {
        abort_unless(DatabaseTables::exists($table), 404);
        $key = DatabaseTables::primaryKey($table);
        abort_if($key === null, 404);

        $record = DB::table($table)->where($key, $id)->first();
        abort_if($record === null, 404);

        $histories = null;
        $historyListUrl = null;
        if (($history = DatabaseTables::history($table)) !== null) {
            [$historyTable, $historyKey] = $history;
            $histories = DB::table($historyTable)->where($historyKey, $record->{$key})
                ->orderByDesc('changed_at')->orderByDesc('id')
                ->paginate(ListPage::PER_PAGE)->withQueryString();
            // 履歴パネルの DB のアイコンで開く、このレコードに絞った変更履歴一覧（D-134-02）
            $historyListUrl = DatabaseTables::listUrl($historyTable, ['column' => $historyKey, 'value' => $record->{$key}]);
        }

        return view('database.blogos-db.show', [
            'table'          => $table,
            'label'          => DatabaseTables::label($table),
            'primaryKey'     => $key,
            'record'         => $record,
            'links'          => $this->links($table, (array) $record),
            'references'     => $this->references($table, $record->{$key}, $history[0] ?? null),
            'historyTable'   => $history[0] ?? null,
            'histories'      => $histories,
            'historyListUrl' => $historyListUrl,
            'historyLinks'   => $histories ? $this->historyLinks($table, $history[0], $histories) : [],
        ]);
    }

    /**
     * 値の横に「（名前 #ID）」で出す、つながる先（列 => [{text, url}]。外部キーの列と、外部キーの定義のない列。D-80-04・D-130-01）
     *
     * @return array<string, list<array{text: string, url: string|null}>>
     */
    protected function links(string $table, array $values): array
    {
        $links = [];
        foreach (array_keys(DatabaseTables::relationColumns($table)) as $column) {
            if (($found = DatabaseTables::linksFor($table, $column, $values[$column] ?? null, $values)) !== []) {
                $links[$column] = $found;
            }
        }

        return $links;
    }

    /**
     * 変更履歴の値の横に出す、つながる先（履歴の id => 列 => [{text, url}]）。
     * 履歴の列のつながる先に加え、変更前・変更後の値は、変わった項目が元のテーブルのつながる先を持つ列（外部キー・LOGICAL_KEYS）なら、そのつながる先を出す
     *
     * @return array<int, array<string, list<array{text: string, url: string|null}>>>
     */
    protected function historyLinks(string $table, string $historyTable, iterable $histories): array
    {
        $relationColumns = DatabaseTables::relationColumns($table);
        $links = [];
        foreach ($histories as $history) {
            $links[$history->id] = $this->links($historyTable, (array) $history);
            if (isset($relationColumns[$history->field])) {
                foreach (['old_value', 'new_value'] as $column) {
                    if (($found = DatabaseTables::linksFor($table, (string) $history->field, $history->{$column}, (array) $history)) !== []) {
                        $links[$history->id][$column] = $found;
                    }
                }
            }
        }

        return $links;
    }

    /**
     * 関連：このレコードを指しているテーブルと件数（1件以上のものだけ。履歴のパネルに出す履歴のテーブルは除く）
     *
     * @return list<array{table: string, label: string|null, column: string, count: int, url: string}>
     */
    protected function references(string $table, mixed $id, ?string $historyTable): array
    {
        return collect(DatabaseTables::referencedBy($table))
            ->reject(fn ($reference) => $reference['table'] === $historyTable)
            ->map(fn ($reference) => $reference + [
                'label' => DatabaseTables::label($reference['table']),
                'count' => DB::table($reference['table'])->where($reference['column'], $id)->count(),
                'url'   => DatabaseTables::listUrl($reference['table'], ['column' => $reference['column'], 'value' => $id]),
            ])
            ->filter(fn ($reference) => $reference['count'] > 0)
            ->values()->all();
    }
}
