<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

/**
 * 画面で集めた行（配列・コレクション）を、見出しで並べ替えてページに分ける一覧（D-177-01。docs/BLOGOS_UI.md 3-8）。
 *
 * 共通の一覧パネル（partials/list/list-panel）と同じ見た目（「全○件」→ 15行でスクロールする表 → 「全○件中 a〜b件を表示」とページ送り）を、
 * 1つの DB のテーブルの一覧ではない表（設定の値・集計・ファイルなど）で出すための部品。表示項目の設定（歯車）と DB のアイコンは置かない。
 * 見出しは partials/list/sortable-head、表の下は $list->rows()->links('partials.list.pager') で出す。
 *
 * 並べ替え：見出しを押すと、昇順（↑）→ 降順（↓）→ 解除（決まった並びに戻る）。覚えない（URL の {name}_sort・{name}_dir）。
 * 決まった並びの項目（$default）は、最初からその見出しに ↑・↓ を出し、押すと昇順 ↔ 降順（BLOGOS_UI 3-9 と同じ。D-153-14）。
 * 値がない（null・空の文字）行は、昇順・降順のどちらでも後ろに置く。同じ値の行は、もとの並びのまま。
 */
class SortableList
{
    /** @var array<string, \Closure> 項目のキー => 行から並べ替えの値を取り出す関数 */
    protected array $sorters;

    /** @var array{0: string, 1: string}|null 今の並び（[キー, 'asc'|'desc']） */
    protected ?array $sort;

    /** @var Collection<int, mixed> 今の並びに並べた全ての行 */
    protected Collection $items;

    protected ?LengthAwarePaginator $page = null;

    /**
     * @param  iterable<mixed>  $items  決まった並びに並べた行
     * @param  string  $name  画面の中の表の名前（URL の引数の頭・ページの名前・表の位置 #{name}）
     * @param  array<string, \Closure|string>  $sorters  並べ替えできる項目（キー => 行から値を取り出す関数（fn）か、行の項目の名前）
     * @param  array{0: string, 1: string}  $default  決まった並び（[キー, 'asc'|'desc']）。行はこの並びで渡す
     */
    public function __construct(iterable $items, protected string $name, array $sorters, protected array $default, ?Request $request = null)
    {
        $request ??= request();
        // 文字列はいつも行の項目の名前として読む（'count'・'url' などが PHP の関数として呼ばれないように。D-183-03）
        $this->sorters = array_map(fn ($sorter) => $sorter instanceof \Closure ? $sorter : fn ($row) => data_get($row, $sorter), $sorters);

        $key = (string) $request->query($name . '_sort', '');
        $dir = (string) $request->query($name . '_dir', '');
        $this->sort = isset($this->sorters[$key]) && in_array($dir, ['asc', 'desc'], true) ? [$key, $dir] : $default;

        $items = ($items instanceof Collection ? $items : collect($items))->values();
        // 決まった並びも並べ直す（値がない行を後ろに置くため。同じ値の行は、渡した並びのまま）
        $this->items = $this->sorted($items);
    }

    /**
     * 今のページの行（1ページ50件。ListPage::PER_PAGE）
     */
    public function rows(): LengthAwarePaginator
    {
        if ($this->page === null) {
            $pageName = $this->name . '_page';
            $current = Paginator::resolveCurrentPage($pageName);
            $this->page = (new LengthAwarePaginator($this->items->forPage($current, ListPage::PER_PAGE)->values(), $this->items->count(), ListPage::PER_PAGE, $current, [
                'path'     => Paginator::resolveCurrentPath(),
                'pageName' => $pageName,
            ]))->withQueryString()->fragment($this->name);
        }

        return $this->page;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function sortable(string $key): bool
    {
        return isset($this->sorters[$key]);
    }

    /**
     * 今の並び（[キー, 'asc'|'desc']）
     *
     * @return array{0: string, 1: string}
     */
    public function sort(): array
    {
        return $this->sort;
    }

    /**
     * 見出しを押したときの URL（ページは1ページ目に戻す）
     */
    public function sortUrl(string $key): string
    {
        [$currentKey, $currentDir] = $this->sort;
        if ($key === $this->default[0]) {
            // 決まった並びの項目：昇順 ↔ 降順（ほかの項目で並べているときは、決まった並びに戻す）。決まった並びになるときは、引数を外す
            $dir = $currentKey === $key ? ($currentDir === 'asc' ? 'desc' : 'asc') : $this->default[1];
            $next = [$key, $dir] === $this->default ? null : [$key, $dir];
        } elseif ($currentKey !== $key) {
            $next = [$key, 'asc'];
        } elseif ($currentDir === 'asc') {
            $next = [$key, 'desc'];
        } else {
            $next = null; // 解除（決まった並びに戻る）
        }

        return request()->fullUrlWithQuery([
            $this->name . '_sort' => $next[0] ?? null,
            $this->name . '_dir'  => $next[1] ?? null,
            $this->name . '_page' => null,
        ]) . '#' . $this->name;
    }

    /**
     * @param  Collection<int, mixed>  $items
     * @return Collection<int, mixed>
     */
    protected function sorted(Collection $items): Collection
    {
        [$key, $dir] = $this->sort;
        $sorter = $this->sorters[$key];
        $rows = $items->map(fn ($row, $index) => [$row, self::value($sorter($row)), $index])->all();
        usort($rows, function ($a, $b) use ($dir) {
            if ($a[1] === null || $b[1] === null) {
                return ($a[1] === null) <=> ($b[1] === null) ?: $a[2] <=> $b[2];
            }
            $compare = is_string($a[1]) || is_string($b[1]) ? strnatcasecmp((string) $a[1], (string) $b[1]) : $a[1] <=> $b[1];

            return ($dir === 'desc' ? -$compare : $compare) ?: $a[2] <=> $b[2];
        });

        return collect(array_column($rows, 0));
    }

    /**
     * 並べ替えの値（日時は時刻の数、空の文字は値なし）
     */
    protected static function value(mixed $value): int|float|string|null
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->getTimestamp();
        }
        if (is_bool($value)) {
            return (int) $value;
        }
        if ($value === null || $value === '') {
            return null;
        }

        return is_int($value) || is_float($value) ? $value : (string) $value;
    }
}
