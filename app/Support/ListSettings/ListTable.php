<?php

namespace App\Support\ListSettings;

use App\Support\DisplayTime;
use App\Support\ListPage;
use App\Support\Slug;
use App\Support\UrlLink;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * 表示項目の設定で出す一覧（全ての対象の一覧で共通。D-153。docs/BLOGOS_UI.md 3-9）。
 *
 * 定義（ListDefinition）と、保存した設定（ListSettingStore）と、URL の条件・並べ替え・ページから、
 * 条件パネルの欄・一覧パネルの「検索条件」・表の見出しとセル・ページ送りを作る。
 *
 * URL の引数（頭に定義の prefix() を付ける）：
 *   f[項目のキー]          文字の「含む」
 *   f[項目のキー][from|to]  範囲（数・日付）
 *   f[項目のキー][]         決まった値・選択のポップアップで選んだもの（つながる先の行の主キー。空の値は __null__）
 *   sort・dir               見出しでの並べ替え（dir は asc・desc。覚えない。O）
 *   page                    ページ（1ページ50件。D-98-01）
 *   searched                条件パネルで検索した（f がなくても、最初の条件（定義の presetFilters）を使わない）
 *
 * 検索の条件は、項目の条件だけ（「検索条件」の表は、いつも実在する項目の名前と値。D-153-16）。最初に開いたときの条件（例：編集案の作業中だけ）も、
 * 項目の条件として持ち、条件パネルの欄を選んだ状態にする。条件パネルにない項目の条件（引き継いだ条件など）も使い、検索しても残す。
 */
final class ListTable
{
    /** 空の値を選ぶときの値 */
    public const NULL = '__null__';

    /** 選んだ値・検索条件をつなぐ文字（D-132-02） */
    public const SEPARATOR = ' / ';

    /** 一覧の対象のテーブルの別名 */
    protected const BASE = 't0';

    protected Catalog $catalog;

    /** @var array<string, ListSource> */
    protected array $sources = [];

    /** @var array<string, ListItem> */
    protected array $items = [];

    /** @var list<array{key: string, label: string|null, search: bool}>|null */
    protected ?array $settings = null;

    /** @var array<string, array<string, mixed>>|null */
    protected ?array $filters = null;

    protected ?LengthAwarePaginator $rows = null;

    protected ?self $history = null;

    /** @var array<string, array<int|string, mixed>> 計算した項目の値（項目のキー => 主キー => 値） */
    protected array $loaded = [];

    /** @var array<string, \Closure> 計算した項目の絞り方（項目のキー => (クエリ, 別名, 条件) => void） */
    protected array $wheres = [];

    public function __construct(public readonly ListDefinition $definition, protected Request $request)
    {
        $definition->setRequest($request);
        $this->catalog = $definition->catalog();
        $this->buildSources();
        $this->buildItems();
    }

    // ------------------------------------------------------------------
    // テーブルと項目
    // ------------------------------------------------------------------

    protected function buildSources(): void
    {
        $base = $this->definition->table();
        $labels = $this->definition->sourceLabels();
        $pk = $this->catalog->primaryKey($base);
        $baseColumns = $this->catalog->columns($base);
        $n = 1;

        $this->sources['base'] = new ListSource('base', 'base', $base, $labels['base'] ?? $this->catalog->label($base), self::BASE);

        // 1対1：この行の列が指す行
        $first = [];
        foreach ($this->catalog->relations($base) as [$column, $target, $key]) {
            $first[] = new ListSource($column, 'one', $target, $labels[$column] ?? $this->catalog->columnName($base, $column), 's' . $n++, [
                'from' => self::BASE . ".{$column}", 'to' => $key,
                'blog' => $key !== $this->catalog->primaryKey($target) && isset($baseColumns['blog_id']) && isset($this->catalog->columns($target)['blog_id']),
            ]);
        }
        // 1対1・1対多：ほかの行がこの行を指す（指す列が一意なら1対1）
        $many = [];
        if ($pk !== null) {
            $references = $this->catalog->references($base);
            $tableCounts = array_count_values(array_column($references, 0));
            foreach ($references as [$table, $column, $unique]) {
                $key = "{$table}@{$column}";
                $label = $labels[$key] ?? $this->catalog->label($table) . ($tableCounts[$table] > 1 ? '（' . $this->catalog->columnName($table, $column) . '）' : '');
                if ($unique) {
                    $first[] = new ListSource($key, 'one', $table, $label, 's' . $n++, ['from' => self::BASE . ".{$pk}", 'to' => $column, 'blog' => false]);
                } else {
                    $many[] = new ListSource($key, 'many', $table, $label, 'm' . $n++, ['from' => self::BASE . ".{$pk}", 'to' => $column, 'blog' => false]);
                }
            }
        }
        // 2つ先の1対1（1対1のテーブルの列が指す行。来た道を戻るつながりと、ブログは除く。Q）
        $second = [];
        foreach ($first as $source) {
            foreach ($this->catalog->relations($source->table) as [$column, $target, $key]) {
                if ($column === $source->join['to'] || $target === 'blogs') {
                    continue;
                }
                $sourceKey = "{$source->key}/{$column}";
                $second[] = new ListSource($sourceKey, 'one', $target, $labels[$sourceKey] ?? $source->label . 'の' . $this->catalog->columnName($source->table, $column), 's' . $n++, [
                    'from' => "{$source->alias}.{$column}", 'to' => $key,
                    'blog' => $key !== $this->catalog->primaryKey($target) && isset($this->catalog->columns($source->table)['blog_id']) && isset($this->catalog->columns($target)['blog_id']),
                ], $source->key, $source->label);
            }
        }

        foreach ([...$first, ...$second, ...$many] as $source) {
            if (! in_array($source->key, $this->definition->hiddenSources(), true)) {
                $this->sources[$source->key] = $source;
            }
        }
        if ($this->definition->computed() !== []) {
            $this->sources['computed'] = new ListSource('computed', 'computed', null, '計算した項目', self::BASE);
        }
    }

    protected function buildItems(): void
    {
        $base = $this->definition->table();
        $pk = $this->catalog->primaryKey($base);
        $formats = $this->definition->formats();
        $definedChoices = $this->definition->choices();
        // 同じテーブルを2回以上選べるときは、テーブル名の後ろに「（日本語名）」を付けて見分ける
        $tableCounts = array_count_values(array_filter(array_map(fn (ListSource $source) => $source->table, $this->sources)));

        foreach ($this->sources as $source) {
            if ($source->kind === 'computed') {
                foreach ($this->definition->computed() as $name => $spec) {
                    $key = "computed.{$name}";
                    $sql = isset($spec['sql']) ? ($spec['sql'])(self::BASE) : null;
                    if (isset($spec['where'])) {
                        $this->wheres[$key] = $spec['where'];
                    }
                    $this->items[$key] = new ListItem($key, $source, $name, $spec['name'], "計算した項目.{$spec['name']}", $spec['type'],
                        array_key_exists('filter', $spec) ? $spec['filter'] : ($sql !== null ? $this->filterFor($spec['type'], $spec['choices'] ?? []) : null),
                        $sql, $spec['choices'] ?? [], true, false, $spec['load'] ?? null, $spec['format'] ?? $formats[$key] ?? null, $spec['name']);
                }

                continue;
            }

            $table = $source->table;
            $display = ($tableCounts[$table] ?? 0) > 1 && $source->kind !== 'base' ? "{$table}（{$source->label}）" : $table;
            if ($source->kind === 'many') {
                $key = "{$source->key}.count";
                $sql = '(select count(*) from ' . $this->wrapTable($this->catalog->sqlTable($table)) . ' as ' . $this->wrap($source->alias)
                    . ' where ' . $this->wrap("{$source->alias}.{$source->join['to']}") . ' = ' . $this->wrap($source->join['from']) . ')';
                $this->items[$key] = new ListItem($key, $source, null, "{$source->label}の数", "{$display}.集計", 'number', 'range', $sql, [], false, false, null, $formats[$key] ?? null, '集計');

                continue;
            }

            $nameColumn = $source->kind === 'one' ? $this->catalog->nameColumn($table) : null;
            foreach ($this->catalog->columns($table) as $column => $type) {
                $key = "{$source->key}.{$column}";
                $columnName = $this->catalog->columnName($table, $column);
                $choices = $definedChoices[$key] ?? $this->catalog->choices($table, $column);
                $filter = $column === $nameColumn && $this->catalog->primaryKey($table) !== null ? 'pick' : $this->filterFor($type, $choices);
                $this->items[$key] = new ListItem($key, $source, $column, $source->kind === 'base' ? $columnName : "{$source->label}の{$columnName}",
                    "{$display}.{$column}", $type, $filter, $this->wrap("{$source->alias}.{$column}"), $choices,
                    $this->catalog->nullable($table, $column) || $source->kind !== 'base', $source->kind === 'base' && ($column === $pk || in_array($column, $this->definition->fixedColumns(), true)),
                    null, $formats[$key] ?? null, $columnName);
            }
        }
    }

    /**
     * 型から、条件パネルの欄の形を決める（決まった値：選ぶ欄、数・日時：範囲、文字：「含む」。N・R）
     *
     * @param  array<string, string>  $choices
     */
    protected function filterFor(string $type, array $choices): ?string
    {
        if ($choices !== []) {
            return 'choice';
        }

        return match ($type) {
            'number', 'date', 'datetime' => 'range',
            'text', 'long'               => 'text',
            default                      => null,
        };
    }

    /**
     * @return array<string, ListSource>
     */
    public function sources(): array
    {
        return $this->sources;
    }

    /**
     * @return array<string, ListItem>
     */
    public function items(): array
    {
        return $this->items;
    }

    public function item(string $key): ?ListItem
    {
        return $this->items[$key] ?? null;
    }

    /**
     * 外せない項目（ID（一覧の対象のテーブルの主キー。B・P）と、定義の fixedColumns。表示項目の一番上に、この順で並べる）
     *
     * @return list<ListItem>
     */
    public function fixedItems(): array
    {
        $base = $this->definition->table();
        $fixed = [];
        foreach ([$this->catalog->primaryKey($base), ...$this->definition->fixedColumns()] as $column) {
            if ($column !== null && isset($this->items["base.{$column}"]) && $this->items["base.{$column}"]->fixed) {
                $fixed[] = $this->items["base.{$column}"];
            }
        }

        return $fixed;
    }

    // ------------------------------------------------------------------
    // 設定
    // ------------------------------------------------------------------

    /**
     * 表示項目（上から順に、表の左から並べる）
     *
     * @return list<array{key: string, label: string|null, search: bool}>
     */
    public function settings(): array
    {
        return $this->settings ??= ListSettingStore::load($this);
    }

    /**
     * 項目の見出し（表示ラベル。空なら日本語名）
     *
     * @param  array{key: string, label: string|null, search: bool}  $setting
     */
    public function heading(array $setting): string
    {
        $label = trim((string) ($setting['label'] ?? ''));

        return $label !== '' ? $label : $this->items[$setting['key']]->name;
    }

    /**
     * 表に出す項目（見出しの順）
     *
     * @return list<array{item: ListItem, heading: string, search: bool}>
     */
    public function columns(): array
    {
        return array_map(fn ($setting) => ['item' => $this->items[$setting['key']], 'heading' => $this->heading($setting), 'search' => $setting['search']], $this->settings());
    }

    // ------------------------------------------------------------------
    // URL の条件・並べ替え
    // ------------------------------------------------------------------

    public function param(string $name): string
    {
        return $this->definition->prefix() . $name;
    }

    /**
     * 検索の条件（検索可にした項目のうち、値の入っているもの。項目のキー => 値）
     *
     * @return array<string, array<string, mixed>>
     */
    public function filters(): array
    {
        if ($this->filters !== null) {
            return $this->filters;
        }
        // 条件パネルのない一覧（履歴パネル）は、検索の条件を持たない
        if (! $this->definition->filterable()) {
            return $this->filters = [];
        }

        // 検索していない（最初に開いた）ときは、定義の最初の条件（presetFilters）。検索したら、URL の条件だけ
        $input = $this->searched() ? $this->request->query($this->param('f'), []) : $this->definition->presetFilters();
        $input = is_array($input) ? $input : [];
        $filters = [];
        // 表示項目の順、続けてそのほかの項目（条件パネルにない項目の条件も使う）
        foreach ($this->filterOrder() as $key) {
            $item = $this->items[$key];
            if (! $item->searchable() || ! array_key_exists($item->key, $input)) {
                continue;
            }
            $value = $input[$item->key];
            $filter = match ($item->filter) {
                'text'           => is_string($value) && trim($value) !== '' ? ['text' => trim($value)] : null,
                // ID（主キー）の集まり（例：詳細の画面の中の一覧の DB のアイコンから開いた。D-160-03）。範囲の形（from・to）でないときだけ
                'range'          => $this->idSetFilter($item, $value) ?? $this->rangeFilter($item, $value),
                'choice', 'pick' => is_array($value) && ($values = array_values(array_unique(array_filter($value, fn ($v) => is_string($v) && $v !== '')))) !== [] ? ['values' => $values] : null,
                default          => null,
            };
            if ($filter !== null) {
                $filters[$item->key] = $filter;
            }
        }

        return $this->filters = $filters;
    }

    /**
     * 条件パネルで検索したか（URL に f か searched がある）。検索していなければ、定義の最初の条件を使う
     */
    public function searched(): bool
    {
        return $this->request->query($this->param('f')) !== null || $this->request->query($this->param('searched')) !== null;
    }

    /**
     * 条件を並べる順（表示項目の順、続けてそのほかの項目）
     *
     * @return list<string>
     */
    protected function filterOrder(): array
    {
        $keys = array_column($this->settings(), 'key');

        return [...$keys, ...array_values(array_diff(array_keys($this->items), $keys))];
    }

    /**
     * 条件を、URL の値の形（f[項目のキー] の値）にする
     *
     * @param  array<string, mixed>  $filter
     */
    public static function filterInput(array $filter): mixed
    {
        return $filter['values'] ?? $filter['text'] ?? ['from' => $filter['from'] ?? '', 'to' => $filter['to'] ?? ''];
    }

    /**
     * 条件パネルの欄にない項目の条件（引き継いだ条件・最初の条件）を、検索しても残すための hidden の欄（名前 => 値）
     *
     * @return array<string, string>
     */
    public function hiddenFilters(): array
    {
        $fields = array_map(fn ($field) => $field['item']->key, $this->filterFields());
        $hidden = [];
        foreach ($this->filters() as $key => $filter) {
            if (! in_array($key, $fields, true)) {
                $hidden[$key] = self::filterInput($filter);
            }
        }

        return $hidden !== [] ? self::flatten([$this->param('f') => $hidden]) : [];
    }

    /**
     * 配列の引数を、hidden の欄の名前（a[b][c]）と値にする
     *
     * @param  array<string, mixed>  $query
     * @return array<string, string>
     */
    protected static function flatten(array $query): array
    {
        $flat = [];
        foreach (explode('&', http_build_query($query)) as $pair) {
            if ($pair !== '') {
                [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
                $flat[urldecode($name)] = urldecode($value);
            }
        }

        return $flat;
    }

    /**
     * @return array{from: string, to: string}|null
     */
    /**
     * ID（主キー）の集まりの条件（値の並び。例：["12", "34"]。行がないときは [ListTable::NULL]）。
     * 主キーの項目で、値が範囲の形（from・to）でない並びのときだけ（D-160-03）。それ以外は null
     *
     * @return array{values: list<string>}|null
     */
    protected function idSetFilter(ListItem $item, mixed $value): ?array
    {
        if (! is_array($value) || ! array_is_list($value) || $value === [] || $item->key !== 'base.' . $this->catalog->primaryKey($this->definition->table())) {
            return null;
        }
        $values = array_values(array_unique(array_filter($value, fn ($v) => is_string($v) && ($v === self::NULL || ctype_digit($v)))));

        return $values !== [] ? ['values' => $values] : null;
    }

    protected function rangeFilter(ListItem $item, mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }
        $valid = fn ($v) => is_string($v) && ($v = trim($v)) !== '' && (in_array($item->type, ['date', 'datetime'], true)
            ? preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 && strtotime($v) !== false
            : is_numeric($v));
        $from = $valid($value['from'] ?? null) ? trim($value['from']) : '';
        $to = $valid($value['to'] ?? null) ? trim($value['to']) : '';

        return $from !== '' || $to !== '' ? ['from' => $from, 'to' => $to] : null;
    }

    /**
     * 見出しでの並べ替え（[項目のキー, asc|desc]。なければ null）
     *
     * @return array{0: string, 1: string}|null
     */
    public function sort(): ?array
    {
        $key = (string) $this->request->query($this->param('sort'), '');
        $dir = (string) $this->request->query($this->param('dir'), 'asc');
        if (! $this->sortableKey($key) || ! in_array($dir, ['asc', 'desc'], true)) {
            // 見出しで並べ替えていないときは、定義の決まった並び（見出しに ↑・↓ を出す。例：変更履歴の更新日時の降順。D-153-14）
            return $this->defaultSort();
        }

        return [$key, $dir];
    }

    /**
     * 定義の決まった並び（[項目のキー, asc|desc]。表示項目にあり、並べ替えられる項目のときだけ。なければ null）
     *
     * @return array{0: string, 1: string}|null
     */
    public function defaultSort(): ?array
    {
        $sort = $this->definition->defaultSort();

        return $sort !== null && $this->sortableKey($sort[0]) && in_array($sort[1], ['asc', 'desc'], true) ? $sort : null;
    }

    protected function sortableKey(string $key): bool
    {
        return $key !== '' && in_array($key, array_column($this->settings(), 'key'), true) && $this->items[$key]->sortable();
    }

    /**
     * 見出しを押したときの URL（昇順 → 降順 → 解除。ページは1ページ目に戻す）
     */
    public function sortUrl(ListItem $item): string
    {
        $query = $this->request->query();
        unset($query[$this->param('page')], $query[$this->param('sort')], $query[$this->param('dir')]);
        $sort = $this->sort();
        $default = $this->defaultSort();
        $next = match (true) {
            $sort === null || $sort[0] !== $item->key => 'asc',
            $sort[1] === 'asc'                        => 'desc',
            default                                   => null,
        };
        // 解除すると決まった並び（今と同じ）に戻るときは、昇順にする。決まった並びと同じになるときは、引数を付けない
        if ($next === null && $default === $sort) {
            $next = 'asc';
        }
        if ($next !== null && $default !== [$item->key, $next]) {
            $query[$this->param('sort')] = $item->key;
            $query[$this->param('dir')] = $next;
        }

        return $this->request->url() . ($query !== [] ? '?' . http_build_query($query) : '');
    }

    // ------------------------------------------------------------------
    // 行
    // ------------------------------------------------------------------

    /**
     * 一覧の対象の行を読むクエリ（いつもの絞り方と、使う1対1のテーブルのつなぎ）
     *
     * @param  list<string>  $sourceKeys
     */
    protected function baseQuery(array $sourceKeys): Builder
    {
        $base = $this->definition->table();
        $query = DB::table($this->catalog->sqlTable($base) . ' as ' . self::BASE);
        $this->definition->scope($query, self::BASE);

        // 2つ先のテーブルは、1つ目のテーブルも続けてつなぐ
        $needed = [];
        foreach ($sourceKeys as $key) {
            $source = $this->sources[$key] ?? null;
            if ($source === null || $source->kind !== 'one') {
                continue;
            }
            if ($source->parent !== null) {
                $needed[$source->parent] = true;
            }
            $needed[$key] = true;
        }
        foreach ($this->sources as $key => $source) {
            if (! isset($needed[$key])) {
                continue;
            }
            $join = $source->join;
            $query->leftJoin($this->catalog->sqlTable($source->table) . ' as ' . $source->alias, function ($on) use ($source, $join) {
                $on->on("{$source->alias}.{$join['to']}", '=', $join['from']);
                if ($join['blog']) {
                    $on->on("{$source->alias}.blog_id", '=', Str::before($join['from'], '.') . '.blog_id');
                }
            });
        }

        return $query;
    }

    /**
     * 表に出す行（今のページの分）
     */
    public function rows(): LengthAwarePaginator
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        $columns = $this->columns();
        $filters = $this->filters();
        $sort = $this->sort();
        $used = array_unique([
            ...array_map(fn ($column) => $column['item']->source->key, $columns),
            ...array_map(fn ($key) => $this->items[$key]->source->key, array_keys($filters)),
        ]);
        $query = $this->baseQuery($used);

        foreach ($filters as $key => $filter) {
            $this->applyFilter($query, $this->items[$key], $filter);
        }

        $pk = $this->catalog->primaryKey($this->definition->table());
        $selects = $pk !== null ? [$this->wrap(self::BASE . ".{$pk}") . ' as __id'] : [];
        foreach ($columns as $i => $column) {
            $item = $column['item'];
            if ($item->expression !== null) {
                $selects[] = "{$item->expression} as c{$i}";
            }
            // 1対1のテーブルの名前の項目は、つながる先の行の詳細へのリンクにする（つながる先の主キーも読む）
            if ($item->filter === 'pick' && ($key = $this->catalog->primaryKey($item->source->table)) !== null) {
                $selects[] = $this->wrap("{$item->source->alias}.{$key}") . " as k{$i}";
            }
        }
        $query->selectRaw(implode(', ', $selects ?: ['1 as __none']));

        if ($sort !== null) {
            $expression = $this->items[$sort[0]]->expression;
            // 空の値は、昇順・降順どちらでも下に置く
            $query->orderByRaw("{$expression} is null")->orderByRaw("{$expression} {$sort[1]}");
        }
        $this->definition->defaultOrder($query, self::BASE);

        $this->rows = $query->paginate(ListPage::PER_PAGE, ['*'], $this->param('page'))->withQueryString();

        // 計算した項目のうち、SQL で読まないものは、行の主キーの一覧から読む
        $ids = collect($this->rows->items())->pluck('__id')->filter(fn ($id) => $id !== null)->all();
        foreach ($columns as $column) {
            $item = $column['item'];
            if ($item->expression === null && $item->load !== null) {
                $this->loaded[$item->key] = $ids !== [] ? ($item->load)($ids) : [];
            }
        }

        return $this->rows;
    }

    /**
     * 検索の条件に合う行の主キーを読むクエリ（並べ替え・ページなし。履歴パネルと、条件を引き継いで開く DB確認の一覧で使う）
     */
    public function idQuery(): Builder
    {
        $filters = $this->filters();
        $query = $this->baseQuery(array_values(array_unique(array_map(fn ($key) => $this->items[$key]->source->key, array_keys($filters)))));
        foreach ($filters as $key => $filter) {
            $this->applyFilter($query, $this->items[$key], $filter);
        }
        $pk = $this->catalog->primaryKey($this->definition->table());

        return $query->select(self::BASE . ".{$pk}");
    }

    /**
     * 履歴パネルの一覧（一覧の対象のテーブルに変更履歴のテーブルがあり、主キーがあるときだけ。D-153-12）
     */
    public function history(): ?self
    {
        if ($this->definition->history() === null || $this->catalog->primaryKey($this->definition->table()) === null) {
            return null;
        }

        return $this->history ??= new self(new Definitions\HistoryList($this->definition, $this), $this->request);
    }

    /**
     * 条件を引き継いで、DB確認の一覧（BlogOS の DB）を開く URL（DB のアイコン。D-153-12・D-153-16）。
     * 今の検索の条件を、開く先の一覧の同じ項目の条件（f）にする（開く先の「検索条件」の表と条件パネルに、その項目の条件として出る）。
     * 履歴パネルの一覧は、元の一覧の条件を、変更履歴のテーブルから見た項目（例：categories の name → category_id の name）にする。
     * 開く先に同じ項目がない条件（計算した項目・1対多の数など）は、引き継がない
     */
    public function carryUrl(string $url): string
    {
        $history = $this->definition instanceof Definitions\HistoryList;
        $list = $history ? $this->definition->parentList() : $this;
        if (! $list->catalog instanceof BlogosCatalog) {
            return $url;
        }
        $via = $history ? $list->definition->history()[1] : null;
        $target = new self(new Definitions\BlogosDbList($this->definition->table()), Request::create('/'));

        $carried = [];
        foreach ($list->filters() as $key => $filter) {
            $from = $list->items[$key];
            [$source, $column] = explode('.', $key, 2);
            $targetKey = match (true) {
                $via === null      => $key,
                $source === 'base' => "{$via}.{$column}",
                default            => "{$via}/{$source}.{$column}",
            };
            $to = $target->item($targetKey);
            if ($to === null || ! $to->searchable()) {
                continue;
            }
            if ($to->filter === $from->filter) {
                $carried[$targetKey] = self::filterInput($filter);
            } elseif ($to->filter === 'pick' && $from->source->kind === 'base' && $from->expression !== null) {
                // 名前の文字・範囲など（元の一覧の対象のテーブルの列）は、開く先では、つながる先を選ぶ条件（その条件に合う行）にする
                $ids = $list->baseQuery([])->tap(fn (Builder $query) => $list->applyFilter($query, $from, $filter))
                    ->pluck(self::BASE . '.' . $list->catalog->primaryKey($list->definition->table()))->map(fn ($id) => (string) $id)->all();
                $carried[$targetKey] = $ids !== [] ? $ids : [self::NULL];
            }
        }
        // 履歴パネルの直近7日の更新日時（DB確認の画面でない画面だけ）は、開く先の更新日時の条件にする（D-162-01）
        if ($history && ($recent = $this->definition->recent()) !== null) {
            $targetKey = 'base.' . Definitions\HistoryList::CHANGED_AT;
            if ($target->item($targetKey)?->searchable()) {
                $carried[$targetKey] = $recent;
            }
        }
        // 一覧が決まった値に絞っている列（例：案の種類）は、開く先でも同じ値にする（履歴パネルからは付けない。D-156-03）
        if (! $history) {
            foreach ($this->definition->carriedFilters() as $targetKey => $value) {
                if ($target->item($targetKey)?->searchable()) {
                    $carried[$targetKey] = $value;
                }
            }
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query(['searched' => 1] + ($carried !== [] ? ['f' => $carried] : []));
    }

    /**
     * 行の色（行の主キー => class。今のページの行の分）
     *
     * @return array<int|string, string>
     */
    public function rowClasses(): array
    {
        $ids = collect($this->rows()->items())->pluck('__id')->filter(fn ($id) => $id !== null)->values()->all();

        return $ids !== [] ? $this->definition->rowClasses($ids) : [];
    }

    /**
     * @param  array<string, mixed>  $filter
     */
    protected function applyFilter(Builder $query, ListItem $item, array $filter): void
    {
        // 計算した項目の、定義が決めた絞り方（例：記事のカテゴリ）
        if (isset($this->wheres[$item->key])) {
            ($this->wheres[$item->key])($query, self::BASE, $filter);

            return;
        }
        $expression = DB::raw($item->expression);
        // ID（主キー）の集まり（idSetFilter。D-160-03）：その ID の行だけ。[ListTable::NULL] だけなら行を出さない
        if ($item->filter === 'range' && isset($filter['values'])) {
            $ids = array_values(array_diff($filter['values'], [self::NULL]));
            $ids !== [] ? $query->whereIn($expression, $ids) : $query->whereRaw('1 = 0');

            return;
        }
        switch ($item->filter) {
            case 'text':
                $query->where($expression, 'like', '%' . addcslashes($filter['text'], '%_\\') . '%');
                break;
            case 'range':
                [$from, $to] = $this->rangeBounds($item, $filter['from'], $filter['to']);
                if ($from !== null) {
                    $query->where($expression, '>=', $from);
                }
                if ($to !== null) {
                    $query->where($expression, '<=', $to);
                }
                break;
            case 'choice':
            case 'pick':
                // 選択のポップアップは、つながる先の行の主キーで絞る
                $column = $item->filter === 'pick' ? DB::raw($this->wrap("{$item->source->alias}." . $this->catalog->primaryKey($item->source->table))) : $expression;
                $values = array_values(array_diff($filter['values'], [self::NULL]));
                $null = in_array(self::NULL, $filter['values'], true);
                $query->where(function (Builder $query) use ($column, $values, $null) {
                    if ($values !== []) {
                        $query->whereIn($column, $values);
                    }
                    if ($null) {
                        $query->orWhereNull($column);
                    }
                });
                break;
        }
    }

    /**
     * 範囲の両端の値。日時の列は、入れた日付の日本時間の0時〜23時59分59秒にし、UTC で保存している列（_at・_gmt）は UTC にする
     *
     * @return array{0: mixed, 1: mixed}
     */
    protected function rangeBounds(ListItem $item, string $from, string $to): array
    {
        if ($item->type !== 'datetime') {
            return [$from !== '' ? $from : null, $to !== '' ? $to : null];
        }
        $timezone = config('blogos.display_timezone', 'Asia/Tokyo');
        $utc = $item->column !== null && preg_match('/(_at|_gmt)$/', $item->column) === 1;
        $bound = function (string $date, bool $end) use ($timezone, $utc) {
            $time = Carbon::parse($date, $timezone);
            $time = $end ? $time->endOfDay() : $time->startOfDay();

            return ($utc ? $time->utc() : $time)->format('Y-m-d H:i:s');
        };

        return [$from !== '' ? $bound($from, false) : null, $to !== '' ? $bound($to, true) : null];
    }

    /**
     * 「検索条件」の表に出す範囲の端の値。日付・日時の項目は yyyy/MM/dd（D-221-01）
     */
    protected function rangeText(ListItem $item, string $value): string
    {
        return $value !== '' && in_array($item->type, ['date', 'datetime'], true) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? DisplayTime::date($value) : $value;
    }

    /**
     * セルに出す値（HtmlString か、そのまま出す文字）
     */
    public function cell(int $index, object $row): HtmlString|string
    {
        $item = $this->columns()[$index]['item'];
        $value = $item->expression !== null ? ($row->{"c{$index}"} ?? null) : ($this->loaded[$item->key][$row->__id ?? ''] ?? null);

        if ($item->format !== null) {
            $formatted = ($item->format)($value, $row);
            if ($formatted !== null) {
                return $formatted instanceof HtmlString ? $formatted : (string) $formatted;
            }
        }
        // 計算した項目が作った HTML（例：まとめた結果の折りたたみ）は、そのまま出す
        if ($value instanceof HtmlString) {
            return $value;
        }
        if ($value === null || $value === '') {
            return '';
        }
        // ID（主キー）は、詳細を開くリンク（ほかの外せない項目（変更履歴の更新日時など）はリンクにしない）
        if ($item->fixed && $item->column === $this->catalog->primaryKey($this->definition->table()) && ($url = $this->definition->recordUrl($item->source->table, $value)) !== null) {
            return new HtmlString('<a href="' . e($url) . '">' . e($value) . '</a>');
        }
        // 1対1のテーブルの名前の項目は、つながる先の詳細を開くリンク
        if ($item->filter === 'pick' && ($related = $row->{"k{$index}"} ?? null) !== null && ($url = $this->definition->recordUrl($item->source->table, $related)) !== null) {
            return new HtmlString('<a href="' . e($url) . '">' . e($value) . '</a>');
        }
        if ($item->choices !== []) {
            return $item->choices[(string) $value] ?? (string) $value;
        }
        if ($item->source->kind === 'many') {
            return number_format((int) $value);
        }
        if ($item->column !== null && $item->source->table !== null) {
            $value = $this->catalog->display($item->source->table, $item->column, $value);
        }
        if (is_string($value) && UrlLink::is($value)) {
            return UrlLink::html($value);
        }
        if ($item->column === 'slug') {
            return (string) Slug::display((string) $value);
        }

        return (string) $value;
    }

    // ------------------------------------------------------------------
    // 条件パネル・検索条件
    // ------------------------------------------------------------------

    /**
     * 条件パネルの欄（検索可にした項目。並びは表示項目の順）。1つもなければ、条件パネルを出さない
     *
     * @return list<array{item: ListItem, heading: string, value: array<string, mixed>|null, options: list<array{0: string, 1: string, 2?: string|null}>, wide: bool}>
     */
    public function filterFields(): array
    {
        $fields = [];
        foreach ($this->settings() as $setting) {
            $item = $this->items[$setting['key']];
            if (! $setting['search'] || ! $item->searchable()) {
                continue;
            }
            $fields[] = [
                'item'    => $item,
                'heading' => $this->heading($setting),
                'value'   => $this->filters()[$item->key] ?? null,
                'options' => match ($item->filter) {
                    'choice' => $this->choiceOptions($item),
                    'pick'   => $this->pickOptions($item),
                    default  => [],
                },
                // 文字・日時の範囲は4つに分けたうちの2つ分、数の範囲・選ぶ欄は1つ分（AA）
                'wide'    => $item->filter === 'text' || ($item->filter === 'range' && in_array($item->type, ['date', 'datetime'], true)),
            ];
        }

        return $fields;
    }

    /**
     * 決まった値の選ぶ欄の選択肢（[値, 名前, 値の英語の名前]）。空になりうる項目は「（空）」も出す。
     * 値の英語の名前は、名前と値が違うときだけ（画面では、名前の後に括弧を付けず薄い色で出す。D-220-03。以前は「名前（値）」の1つの文字）
     *
     * @return list<array{0: string, 1: string, 2: string|null}>
     */
    protected function choiceOptions(ListItem $item): array
    {
        $options = [];
        foreach ($item->choices as $value => $label) {
            $options[] = [(string) $value, $label, $label === (string) $value ? null : (string) $value];
        }
        if ($item->nullable) {
            $options[] = [self::NULL, '（空）', null];
        }

        return $options;
    }

    /**
     * 選択のポップアップの選択肢（[つながる先の行の主キー, 名称]）。一覧の行がつながっている行だけ（名称の順）
     *
     * @return list<array{0: string, 1: string}>
     */
    public function pickOptions(ListItem $item): array
    {
        $key = $this->catalog->primaryKey($item->source->table);
        $id = $this->wrap("{$item->source->alias}.{$key}");
        $rows = $this->baseQuery([$item->source->key])
            ->whereNotNull(DB::raw($id))
            ->selectRaw("distinct {$id} as id, {$item->expression} as name")
            ->orderByRaw("{$item->expression}")
            ->limit(2000)
            ->get();

        $options = $rows->map(fn ($row) => [(string) $row->id, (string) ($row->name ?? '') !== '' ? (string) $row->name : "#{$row->id}"])->all();
        $options[] = [self::NULL, '（なし）'];

        return $options;
    }

    /**
     * 一覧パネルの「検索条件」（見出し => 値。いつもの条件を先に）
     *
     * @return array<string, string>
     */
    public function conditions(): array
    {
        $conditions = $this->definition->fixedConditions();
        $settings = array_column($this->settings(), null, 'key');
        foreach ($this->filters() as $key => $filter) {
            $item = $this->items[$key];
            // 見出しは、表示項目にあれば表示ラベル、なければ項目の日本語名（いつも実在する項目の名前。D-153-16）
            $conditions[isset($settings[$key]) ? $this->heading($settings[$key]) : $item->name] = match ($item->filter) {
                'text'   => "「{$filter['text']}」を含む",
                // ID の集まり（D-160-03）は、ID を全部並べる。範囲の両端が同じ値なら、その値だけ
                'range'  => isset($filter['values'])
                    ? (($ids = array_values(array_diff($filter['values'], [self::NULL]))) !== [] ? implode(self::SEPARATOR, $ids) : '（なし）')
                    : ($filter['from'] === $filter['to'] ? $this->rangeText($item, $filter['from']) : $this->rangeText($item, $filter['from']) . '〜' . $this->rangeText($item, $filter['to'])),
                default  => implode(self::SEPARATOR, $this->optionNames($item, $filter['values'])),
            };
        }

        return $conditions;
    }

    /**
     * 選んだ値の名前
     *
     * @param  list<string>  $values
     * @return list<string>
     */
    protected function optionNames(ListItem $item, array $values): array
    {
        // 決まった値は、名前だけ（条件パネルの「名前（値）」の値は付けない。D-153-16）
        $names = $item->filter === 'pick'
            ? collect($this->pickOptions($item))->mapWithKeys(fn ($option) => [$option[0] => $option[1]])
            : collect($item->choices)->map(fn ($label) => (string) $label)->put(self::NULL, '（空）');

        return array_map(fn ($value) => $names[$value] ?? $value, $values);
    }

    /**
     * 条件パネルの「検索」で送る、この画面のほかの引数（並べ替えと、定義が残すもの）
     *
     * @return array<string, string>
     */
    public function keptQuery(): array
    {
        $keep = [$this->param('sort'), $this->param('dir'), ...$this->definition->keepParams()];
        $kept = [];
        foreach ($this->request->query() as $name => $value) {
            // 1つの画面のもう1つの一覧の条件も残す（②）
            if (in_array($name, $keep, true) || (! str_starts_with((string) $name, $this->definition->prefix()) && $this->definition->prefix() !== '')) {
                $kept[$name] = $value;
            }
        }
        // 配列の引数（引き継いだ条件の src_q など）は、hidden の欄の名前（a[b][c]）に開く
        $query = [];
        foreach (explode('&', http_build_query($kept)) as $pair) {
            if ($pair !== '') {
                [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
                $query[urldecode($name)] = urldecode($value);
            }
        }

        return $query;
    }

    // ------------------------------------------------------------------
    // 表示項目のポップアップ
    // ------------------------------------------------------------------

    /**
     * 表示項目のポップアップに渡す値（JavaScript。public/js/list-settings.js）
     *
     * @return array<string, mixed>
     */
    public function modalData(): array
    {
        return [
            'sources'  => array_values(array_map(fn (ListSource $source) => ['key' => $source->key, 'label' => $source->optionLabel(), 'kind' => $source->kind], $this->sources)),
            'items'    => array_values(array_map(fn (ListItem $item) => [
                'key'        => $item->key,
                'source'     => $item->source->key,
                'column'     => $item->source->kind === 'many' ? '集計' : ($item->source->kind === 'computed' ? $item->name : $item->column),
                'columnName' => $item->columnName ?? $item->name,
                'qualified'  => $item->qualified,
                'name'       => $item->name,
                'fixed'      => $item->fixed,
                'searchable' => $item->searchable(),
            ], $this->items)),
            'settings'   => $this->settings(),
            'filterable' => $this->definition->filterable(),
        ];
    }

    /**
     * 画面の中の要素の id に使う名前（設定のキーから）
     */
    public function domId(): string
    {
        return 'list-' . trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $this->definition->key()), '-');
    }

    // ------------------------------------------------------------------

    protected function wrap(string $value): string
    {
        return DB::connection()->getQueryGrammar()->wrap($value);
    }

    protected function wrapTable(string $table): string
    {
        return DB::connection()->getQueryGrammar()->wrapTable($table);
    }
}
