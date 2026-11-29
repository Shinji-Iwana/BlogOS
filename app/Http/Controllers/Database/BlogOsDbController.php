<?php

namespace App\Http\Controllers\Database;

use App\Http\Controllers\Controller;
use App\Repositories\BlogRepository;
use App\Support\DatabaseTables;
use App\Support\ListPage;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * BlogOS の DB の全テーブルの一覧・詳細（DB確認画面。XServer情報の「テーブルごとの件数と容量」から開く。D-80）。
 * URL は /database/blogos-db/…。名前（BlogOsDbController・views/database/blogos-db・database.blogos-db.*）は、WordPress の DB の画面（WordPressDbController）とそろえる（D-137-01。以前は TableRecordController）。
 *
 * 取り込んだ WordPress のデータの11テーブルと同じ形（一覧：条件・一覧（以前は「レコード」。D-146-02）。詳細：詳細・関連・変更履歴）で、どのテーブルも出す。
 * 閲覧だけで、変更はしない。blog_id があるテーブルは、選択中のブログと、どのブログにも属さない行を出す（ブログの情報のテーブルは全て出す）。
 */
class BlogOsDbController extends Controller
{
    public function __construct(
        protected BlogRepository $blogRepository
    ) {
    }

    public function index(Request $request, string $table)
    {
        abort_unless(DatabaseTables::exists($table), 404);

        $key = DatabaseTables::primaryKey($table);
        $keyword = trim((string) $request->query('q', ''));
        $searchColumns = DatabaseTables::searchColumns($table);

        // 関連のパネルからの絞り込み（column=value。外部キーの列だけ）。指定したレコードにつながる行を全て出すため、ブログでは絞らない
        $filterColumn = (string) $request->query('column', '');
        $filterColumn = array_key_exists($filterColumn, DatabaseTables::foreignKeys($table)) ? $filterColumn : null;
        $filterValue = $filterColumn !== null ? (string) $request->query('value', '') : null;
        // 値が空（「条件」パネルの選ぶ欄の「（指定なし）」）なら、絞り込まない（D-148-03）
        if ($filterValue === '') {
            $filterColumn = $filterValue = null;
        }

        // 指定した行と、その子・孫（branch=主キー。親子をたどる列のあるテーブルだけ。カテゴリ一覧で親カテゴリを絞り込んだときの DB のアイコンから開く。D-146-01）
        $branch = $request->filled('branch') && DatabaseTables::treeColumn($table) !== null ? (string) $request->query('branch') : null;
        $branchIds = $branch !== null ? DatabaseTables::branchIds($table, $branch) : [];
        $branch = $branchIds !== [] ? $branch : null;

        $blog = $this->blogRepository->findSelected();
        $scoped = $filterColumn === null && DatabaseTables::scopedByBlog($table);

        $query = DB::table($table)
            ->when($scoped, fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('blog_id')->when($blog, fn (Builder $query) => $query->orWhere('blog_id', $blog->id))))
            ->when($filterColumn !== null, fn (Builder $query) => $query->where($filterColumn, $filterValue))
            ->when($branch !== null, fn (Builder $query) => $query->whereIn($key, $branchIds))
            ->when($keyword !== '' && $searchColumns !== [], function (Builder $query) use ($searchColumns, $keyword) {
                $query->where(function (Builder $query) use ($searchColumns, $keyword) {
                    foreach ($searchColumns as $column) {
                        $query->orWhere($column, 'like', '%' . addcslashes($keyword, '%_\\') . '%');
                    }
                });
            });

        // カテゴリは、カテゴリ一覧（/categories）と同じ親子の順に並べ、名前の列を深さで字下げする（D-147-02）。ほかのテーブルは主キーの降順（新しい順）
        $treeColumn = DatabaseTables::treeOrderColumn($table);
        $depths = [];
        if ($treeColumn !== null && $key !== null) {
            [$ordered, $depths] = DatabaseTables::treeOrder($table, $query->orderBy($treeColumn)->orderBy($key)->get());
            $records = ListPage::of($ordered);
        } else {
            $records = $query->when($key !== null, fn (Builder $query) => $query->orderByDesc($key))
                ->paginate(ListPage::PER_PAGE)
                ->withQueryString();
        }

        // 一覧のパネルの一番上の「絞り込み条件」（項目名 => 値。D-146-01。BLOGOS_UI 3-8）。選択中のブログで絞る説明も、ここに出す。
        // 選択中のブログ以外の条件は、1つずつ「解除」できる（その条件だけを外した一覧の URL。ページは1ページ目に戻す。D-147-01）
        $without = fn (array $keys) => route('database.blogos-db.index', ['table' => $table] + Arr::except($request->query(), [...$keys, 'page']));
        $conditions = [];
        // 選択中のブログで絞ること：項目名はほかの条件と同じく列名（blog_id）、値は「ID（ブログの名前）の行と、どのブログにも属さない行」（D-147-01）
        if ($scoped) {
            $conditions['blog_id'] = ($blog ? $blog->id . '（' . $blog->display_name . '）の行と、' : '') . 'どのブログにも属さない行';
        }
        if ($filterColumn !== null) {
            // 値は「ID（名前）」（選択中のブログと同じ形。D-148-05）
            $conditions[$filterColumn] = ['value' => DatabaseTables::idWithName(DatabaseTables::foreignKeys($table)[$filterColumn], $filterValue), 'clear' => $without(['column', 'value'])];
        }
        if ($branch !== null) {
            $conditions[$key] = ['value' => DatabaseTables::idWithName($table, $branch) . 'と、その子・孫（' . DatabaseTables::treeColumn($table) . ' でたどる）', 'clear' => $without(['branch'])];
        }
        if ($keyword !== '' && $searchColumns !== []) {
            $conditions['文字（' . implode(' / ', $searchColumns) . '）'] = ['value' => $keyword, 'clear' => $without(['q'])];
        }

        return view('database.blogos-db.index', [
            'conditions'    => $conditions,
            'branch'        => $branch,
            'table'         => $table,
            'label'         => DatabaseTables::label($table),
            'primaryKey'    => $key,
            'columns'       => DatabaseTables::listColumns($table),
            'searchColumns' => $searchColumns,
            'records'       => $records,
            // 親子の順に並べたとき：兄弟の並びの列（名前の列。ここを字下げする）と、主キー => 深さ（D-147-02）
            'treeColumn'    => $treeColumn,
            'depths'        => $depths,
            // 名前を出す列（値 => {text, url}）と、日本語の名前を出す列（値 => 名前）。D-148-02
            'names'         => DatabaseTables::listNames($table, $records->items()),
            'valueLabels'   => DatabaseTables::listValueLabels($table),
            // 「条件」パネルの、つながる先の行を選ぶ欄（D-148-03・D-148-04）
            'selectFilter'  => DatabaseTables::selectFilter($table, $blog?->id),
            'keyword'       => $keyword,
            'filterColumn'  => $filterColumn,
            'filterValue'   => $filterValue,
            'scoped'        => $scoped,
            'blog'          => $blog,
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
            // 変更履歴パネルの DB のアイコンで開く、このレコードに絞った変更履歴一覧（D-134-02）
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
     * 関連：このレコードを指しているテーブルと件数（1件以上のものだけ。変更履歴のパネルに出す履歴のテーブルは除く）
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
