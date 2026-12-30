<?php

namespace Tests\Feature;

use App\Support\ListPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;
use Tests\TestCase;

/**
 * 表の一覧のページ送り（D-98-01）と、表示件数の行（D-98-02）
 */
class ListPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_items_are_split_into_pages_of_fifty_keeping_keys(): void
    {
        $items = array_combine(range(101, 220), range(1, 120));

        Paginator::currentPageResolver(fn () => 3);
        $page = ListPage::of($items);

        $this->assertSame(50, $page->perPage());
        $this->assertSame(120, $page->total());
        $this->assertSame(20, $page->count());
        // フォームの行の番号に使う画面があるため、キーは元のまま
        $this->assertSame(201, $page->getCollection()->keys()->first());
    }

    public function test_material_list_is_paged_by_fifty(): void
    {
        $blog = \App\Models\Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        foreach (range(1, 51) as $n) {
            \App\Models\Material::create(['blog_id' => $blog->id, 'kind' => \App\Enums\MaterialKind::Book, 'status' => \App\Enums\MaterialStatus::Active, 'name' => sprintf('教本%02d', $n)]);
        }
        $this->actingAs(\App\Models\User::factory()->create());

        // 1ページ目は50件。件数は全件。2ページ目に残りの1件
        $this->get(route('materials.index'))->assertOk()
            ->assertSee('<h1>教材一覧</h1>', false)
            ->assertSee('<p class="list-count">全 51<span class="num-unit">件</span></p>', false)->assertSee('全 51<span class="num-unit">件</span> 中 1〜50<span class="num-unit">件</span> を表示', false)
            ->assertSee('教本50')->assertDontSee('教本51');
        $this->get(route('materials.index', ['page' => 2]))->assertOk()
            ->assertSee('<p class="list-count">全 51<span class="num-unit">件</span></p>', false)->assertSee('全 51<span class="num-unit">件</span> 中 51〜51<span class="num-unit">件</span> を表示', false)
            ->assertSee('教本51')->assertDontSee('教本50');
    }

    public function test_image_list_is_paged_by_fifty(): void
    {
        $blog = \App\Models\Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        foreach (range(1, 51) as $n) {
            \App\Models\Image::create(['blog_id' => $blog->id, 'kind' => \App\Enums\ImageKind::Illustration, 'status' => \App\Enums\ImageStatus::Draft, 'title' => sprintf('図%02d', $n)]);
        }
        $this->actingAs(\App\Models\User::factory()->create());

        // 新しい順。1ページ目は50件（図51〜図02）、2ページ目に残りの1件（図01）。画面の名前は「画像」（D-174-04）、
        // 件数とページ送りは共通の一覧パネルと同じ形（D-174-03）
        $this->get(route('images.index'))->assertOk()
            ->assertSee('<h1>画像</h1>', false)
            ->assertSee('<p class="list-count">全 51<span class="num-unit">件</span></p>', false)->assertSee('全 51<span class="num-unit">件</span> 中 1〜50<span class="num-unit">件</span> を表示', false)
            ->assertSee('図51')->assertDontSee('図01');
        $this->get(route('images.index', ['page' => 2]))->assertOk()
            ->assertSee('全 51<span class="num-unit">件</span> 中 51〜51<span class="num-unit">件</span> を表示', false)
            ->assertSee('図01')->assertDontSee('図02');
    }

    public function test_count_line_is_short_below_fifty_and_full_from_fifty(): void
    {
        Paginator::currentPageResolver(fn () => 1);

        $render = fn (int $total, ?string $order = null) => trim(view('partials.history-count', ['paginator' => ListPage::of($total > 0 ? range(1, $total) : [])] + ($order ? ['order' => $order] : []))->render());

        $this->assertSame('<p>表示件数：49件（新しい順）</p>', $render(49));
        $this->assertSame('<p>表示件数：0件（取りこぼしの多い順）</p>', $render(0, '取りこぼしの多い順'));
        $this->assertSame('<p>表示件数：50件（新しい順、最大50件。全50件をページに分けて表示）</p>', $render(50));
        $this->assertSame('<p>表示件数：50件（新しい順、最大50件。全1,648件をページに分けて表示）</p>', $render(1648));
    }

    /**
     * 表のセルの日時（日時・日付だけ・時刻だけ）は、全ての表で1行にし、折り返さない（D-153-14。以前の、一覧は日付と時刻の2行にする D-111-01 はやめた）。
     * 全画面の表（table.data）に効かせるため、画面ごとではなく、共通の JS・CSS で行う
     */
    public function test_date_time_cells_are_one_line_without_wrapping(): void
    {
        $js = file_get_contents(public_path('js/blogos.js'));
        // 中身が日時・日付・時刻だけのセルを見つけ、1つの .dt で包む（2行に分けない）
        $this->assertStringContainsString('tables.forEach(dateTimes);', $js);
        $this->assertMatchesRegularExpression('/const DATE_TIME = .+;\s+const DATE_ONLY = .+;\s+const TIME_ONLY = .+;/', $js);
        $this->assertStringContainsString("box.className = 'dt';", $js);
        $this->assertStringContainsString('box.textContent = text;', $js);
        $this->assertStringNotContainsString('dt-date', $js);
        $this->assertStringNotContainsString('twoLines', $js);
        $this->assertStringNotContainsString('dt-inline', $js);
        // 日時のある表は、長い文章のセルが細くなりすぎたら、カードの形にする
        $this->assertStringContainsString("if (!table.querySelector('.cell-dt, .cell-nowrap')) {", $js);

        $css = file_get_contents(public_path('css/blogos.css'));
        $this->assertMatchesRegularExpression('/table\.data > \* > tr > \.cell-dt \{\s+white-space: nowrap;\s+overflow-wrap: normal;\s+\}/', $css);
        $this->assertMatchesRegularExpression('/\.dt \{\s+white-space: nowrap;\s+overflow-wrap: normal;\s+font-variant-numeric: tabular-nums;\s+\}/', $css);
        $this->assertStringNotContainsString('.dt > span', $css);
        $this->assertStringNotContainsString('.dt-inline', $css);
    }

    /**
     * 一覧の表の、中身が ID だけ・金額だけのセルは、折り返さずに出す（D-116-01）。詳細画面の「項目名と値」の表は変えない。
     * 日時と同じく、画面ごとではなく、共通の JS・CSS で行う
     */
    public function test_id_and_money_cells_in_lists_do_not_wrap(): void
    {
        $js = file_get_contents(public_path('js/blogos.js'));
        $this->assertStringContainsString('tables.forEach(noWraps);', $js);
        // 一覧（列の見出しの行がある表）だけ
        $this->assertMatchesRegularExpression('/function noWraps\(table\) \{\s+if \(headerRow\(table\) === null\) \{\s+return;/', $js);
        $this->assertStringContainsString("cell.classList.add('cell-nowrap');", $js);

        // 当てはまる値・当てはまらない値（JS の正規表現を、そのまま PHP で試す）
        $pattern = fn (string $name) => preg_match('~const ' . $name . ' = /(.+)/;~', $js, $m) ? '/' . $m[1] . '/u' : $this->fail("{$name} がない");
        $id = $pattern('ID_VALUE');
        $money = $pattern('MONEY_VALUE');
        foreach (['194', '#181', '3231'] as $value) {
            $this->assertMatchesRegularExpression($id, $value);
        }
        foreach (['$0.1', '$1,234.5678', '$10', '¥1,234', '＋ $0.20', '− $0.2693', '1,234円', '+¥0'] as $value) {
            $this->assertMatchesRegularExpression($money, $value);
        }
        foreach (['#181 #182', 'ID 194', 'abc', '2026-11-22'] as $value) {
            $this->assertDoesNotMatchRegularExpression($id, $value);
        }
        foreach (['1回 $0.01', '文章の入力 $5・画像の入力 $8', '$', '0.1', '$0.1（目安）'] as $value) {
            $this->assertDoesNotMatchRegularExpression($money, $value);
        }

        $css = file_get_contents(public_path('css/blogos.css'));
        $this->assertMatchesRegularExpression('/table\.data > \* > tr > \.cell-nowrap \{\s+white-space: nowrap;\s+overflow-wrap: normal;/', $css);
    }

    /**
     * 一覧の表の、中身が数値（件数）・バージョン・容量・時間だけのセルも、折り返さずに出す（D-116-02）
     */
    public function test_number_version_size_and_duration_cells_in_lists_do_not_wrap(): void
    {
        $js = file_get_contents(public_path('js/blogos.js'));
        $this->assertStringContainsString('const NOWRAP_VALUES = [ID_VALUE, MONEY_VALUE, NUMBER_VALUE, VERSION_VALUE, SIZE_VALUE, DURATION_VALUE];', $js);
        $this->assertStringContainsString('if (NOWRAP_VALUES.some((pattern) => pattern.test(text))) {', $js);

        $pattern = fn (string $name) => preg_match('~const ' . $name . ' = /(.+)/;~', $js, $m) ? '/' . $m[1] . '/u' : $this->fail("{$name} がない");
        $cases = [
            // 件数は「件」が付くものも付かないものも
            'NUMBER_VALUE'   => [['2,801', '0.000', '61', '-3', '0件', '2,801件', '12 件'], ['2,801人', '1・2', 'abc', '']],
            'VERSION_VALUE'  => [['13.43.0', '8.4.28', '5.7.16', 'v1.2.3', '10.6.12-MariaDB', '6.8.3.1'], ['13', 'gpt-6-luna', 'topic_planning 1.0.0', '第2版 1-2-3']],
            'SIZE_VALUE'     => [['717.8 KB', '3.2 MB', '9MB', '512 B', '1.2GiB', '1,024KB'], ['KB', '3.2 MB（2件）', '約3MB']],
            'DURATION_VALUE' => [['6.7秒', '18ms', '84分24秒', '1時間2分3秒', '3日', '0.5秒'], ['1回 $0.01', '12〜34秒で1周', '秒', '84分 24秒']],
        ];
        foreach ($cases as $name => [$matches, $others]) {
            foreach ($matches as $value) {
                $this->assertMatchesRegularExpression($pattern($name), $value, "{$name}：{$value}");
            }
            foreach ($others as $value) {
                $this->assertDoesNotMatchRegularExpression($pattern($name), $value, "{$name}：{$value}");
            }
        }
    }

    /**
     * 表の文字の揃え方（D-118-01）：一覧の表は、列の見出しは中央揃え・値は左揃え（数値の列は右揃え。D-118-02）。「項目名と値」の2列の表は、どちらも左揃え。
     * 共通の CSS・JS で行い、画面ごとに style="text-align:…" を書かない
     */
    public function test_table_headers_are_centered_and_values_are_left_aligned(): void
    {
        $css = file_get_contents(public_path('css/blogos.css'));
        $this->assertMatchesRegularExpression('/table\.data > tr > td \{\s+text-align: left;\s+\}/', $css);
        $this->assertMatchesRegularExpression('/table\.data > thead > tr > th,\s+table\.data > \* > tr\.table-header-row > th,\s+table\.data > tr\.table-header-row > th \{\s+text-align: center;\s+\}/', $css);
        // 数値の列は右揃え、判定の基準の記号は中央揃え（D-118-02）
        $this->assertMatchesRegularExpression('/table\.data > \* > tr > \.cell-num,\s+table\.data > tr > \.cell-num \{\s+text-align: right;\s+\}/', $css);
        $this->assertMatchesRegularExpression('/table\.data\.evaluation-criteria > tbody > tr > th \{\s+text-align: center;\s+\}/', $css);
        $this->assertStringContainsString('<td class="cell-num">{{ number_format($row[\'requests\']) }}</td>', file_get_contents(resource_path('views/ai/credits/index.blade.php')));

        // thead のない一覧の表の、列の見出しの行にも印を付ける
        $this->assertMatchesRegularExpression("/if \(!header\) \{\s+return;\s+\}\s+\/\/[^\n]+\s+header\.classList\.add\('table-header-row'\);/", file_get_contents(public_path('js/blogos.js')));

        $views = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS));
        $aligned = [];
        foreach ($views as $file) {
            if (str_ends_with($file->getFilename(), '.blade.php') && preg_match('/style="[^"]*text-align/', file_get_contents($file->getPathname()))) {
                $aligned[] = $file->getFilename();
            }
        }
        $this->assertSame([], $aligned, '画面に style="text-align:…" があります。表の揃え方は共通の CSS に任せてください。');
    }
}
