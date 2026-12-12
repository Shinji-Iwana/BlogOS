<?php

namespace Tests\Unit;

use App\Support\SortableList;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * 画面で集めた行を、見出しで並べ替えてページに分ける一覧（D-177-01）
 */
class SortableListTest extends TestCase
{
    private const ROWS = [
        ['name' => 'b', 'size' => 10, 'version' => '8.10.0'],
        ['name' => 'a', 'size' => null, 'version' => '8.9.1'],
        ['name' => 'c', 'size' => 5, 'version' => '8.4.28'],
    ];

    private function list(array $query = []): SortableList
    {
        $request = Request::create('http://localhost/x', 'GET', $query);
        $this->app->instance('request', $request);

        return new SortableList(self::ROWS, 'items', ['name' => 'name', 'size' => 'size', 'version' => 'version'], ['name', 'asc'], $request);
    }

    public function test_default_sort_and_header_cycle(): void
    {
        // 決まった並び（名前の昇順）
        $list = $this->list();
        $this->assertSame(['name', 'asc'], $list->sort());
        $this->assertSame(['a', 'b', 'c'], $list->rows()->pluck('name')->all());
        // 決まった並びの項目は、押すと降順 → 昇順（引数なし）
        $this->assertStringContainsString('items_sort=name&items_dir=desc', $list->sortUrl('name'));
        $this->assertStringEndsWith('#items', $list->sortUrl('name'));
        $this->assertStringNotContainsString('items_sort', $this->list(['items_sort' => 'name', 'items_dir' => 'desc'])->sortUrl('name'));
        // ほかの項目は、昇順 → 降順 → 解除
        $this->assertStringContainsString('items_sort=size&items_dir=asc', $list->sortUrl('size'));
        $this->assertStringContainsString('items_sort=size&items_dir=desc', $this->list(['items_sort' => 'size', 'items_dir' => 'asc'])->sortUrl('size'));
        $this->assertStringNotContainsString('items_sort', $this->list(['items_sort' => 'size', 'items_dir' => 'desc'])->sortUrl('size'));
        // 並べ替えると1ページ目に戻す
        $this->assertStringNotContainsString('items_page', $this->list(['items_page' => 2])->sortUrl('size'));
    }

    public function test_values_are_compared_naturally_and_empty_values_go_last(): void
    {
        $this->assertSame(['c', 'b', 'a'], $this->list(['items_sort' => 'size', 'items_dir' => 'asc'])->rows()->pluck('name')->all());
        $this->assertSame(['b', 'c', 'a'], $this->list(['items_sort' => 'size', 'items_dir' => 'desc'])->rows()->pluck('name')->all());
        // バージョンは数の並び（8.4.28 < 8.9.1 < 8.10.0）
        $this->assertSame(['c', 'a', 'b'], $this->list(['items_sort' => 'version', 'items_dir' => 'asc'])->rows()->pluck('name')->all());
        // 知らない項目・向きは、決まった並び
        $this->assertSame(['name', 'asc'], $this->list(['items_sort' => 'nope', 'items_dir' => 'asc'])->sort());
    }

    public function test_rows_are_paged_by_fifty(): void
    {
        $rows = collect(range(1, 51))->map(fn ($i) => ['name' => sprintf('n%03d', $i)]);
        $request = Request::create('http://localhost/x', 'GET', ['items_page' => 2]);
        $this->app->instance('request', $request);
        $list = new SortableList($rows, 'items', ['name' => 'name'], ['name', 'asc'], $request);

        $this->assertSame(51, $list->rows()->total());
        $this->assertSame(['n051'], $list->rows()->pluck('name')->all());
    }

    /**
     * 項目の名前が PHP の関数の名前（count・url）と同じでも、行の項目の値で並べる（D-183-03）
     */
    public function test_string_sorters_are_field_names_even_if_they_name_functions(): void
    {
        $rows = [(object) ['url' => '/b', 'count' => 2], (object) ['url' => '/c', 'count' => 10], (object) ['url' => '/a', 'count' => 1]];
        $request = Request::create('http://localhost/x', 'GET', ['items_sort' => 'url', 'items_dir' => 'asc']);
        $this->app->instance('request', $request);
        $this->assertSame(['/a', '/b', '/c'], (new SortableList($rows, 'items', ['url' => 'url', 'count' => 'count'], ['count', 'desc'], $request))->rows()->pluck('url')->all());

        $request = Request::create('http://localhost/x', 'GET', ['items_sort' => 'count', 'items_dir' => 'asc']);
        $this->app->instance('request', $request);
        $this->assertSame([1, 2, 10], (new SortableList($rows, 'items', ['url' => 'url', 'count' => 'count'], ['url', 'asc'], $request))->rows()->pluck('count')->all());
    }
}
