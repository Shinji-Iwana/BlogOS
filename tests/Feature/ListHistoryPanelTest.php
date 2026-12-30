<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 一覧の共通の形（D-153-12）：DB のアイコンが一覧の検索条件を引き継ぐこと、一覧パネルの下の履歴パネル、表の高さ（15行）。
 * 表の値がないセルの「-」（D-153-13）。
 */
class ListHistoryPanelTest extends TestCase
{
    use RefreshDatabase;

    protected Blog $blog;

    /** @var array<string, int> */
    protected array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        // 今は 2026-12-05 12:00（日本時間）。履歴パネルの直近7日は 2026-11-29〜2026-12-05（D-162-01）
        Carbon::setTestNow(Carbon::parse('2026-12-05 03:00:00', 'UTC'));

        $this->actingAs(User::factory()->create());
        $this->blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $other = Blog::create(['home' => 'https://other.example.test', 'display_name' => 'Other Blog']);
        $this->ids['js'] = DB::table('categories')->insertGetId(['blog_id' => $this->blog->id, 'wordpress_id' => 10, 'name' => 'JavaScript', 'slug' => 'js']);
        $this->ids['basic'] = DB::table('categories')->insertGetId(['blog_id' => $this->blog->id, 'wordpress_id' => 11, 'name' => '基礎', 'slug' => 'js-basic', 'parent_id' => $this->ids['js']]);
        $this->ids['php'] = DB::table('categories')->insertGetId(['blog_id' => $this->blog->id, 'wordpress_id' => 12, 'name' => 'PHP', 'slug' => 'php']);
        $this->ids['other'] = DB::table('categories')->insertGetId(['blog_id' => $other->id, 'wordpress_id' => 10, 'name' => 'JavaScript', 'slug' => 'js']);

        $history = fn (string $category, string $field, string $new, string $at) => DB::table('category_histories')->insertGetId([
            'blog_id' => $category === 'other' ? $other->id : $this->blog->id, 'category_id' => $this->ids[$category], 'change_set_id' => (string) Str::uuid(),
            'field' => $field, 'old_value' => null, 'new_value' => $new, 'source' => 'wp_sync', 'changed_at' => Carbon::parse($at),
        ]);
        $this->ids['h-js'] = $history('js', 'name', 'JavaScript', '2026-12-01 01:00:00');
        $this->ids['h-basic'] = $history('basic', 'slug', 'js-basic', '2026-12-03 01:00:00');
        $this->ids['h-php'] = $history('php', 'name', 'PHP', '2026-12-02 01:00:00');
        $this->ids['h-other'] = $history('other', 'name', 'JavaScript', '2026-12-04 01:00:00');
    }

    /**
     * 履歴パネル：一覧パネルの下に出し、一覧の検索条件に合う行の履歴だけを、更新日時の新しい順に出す。「検索条件」の表は一覧と同じ。
     * アイコンは DB と設定（歯車）の2つだけ。外せない項目は ID と更新日時
     */
    public function test_history_panel_follows_list_conditions(): void
    {
        $response = $this->get(route('categories.index', ['f' => ['base.name' => 'a']]))->assertOk();
        $html = $response->getContent();

        $list = $response->viewData('list');
        $history = $list->history();
        $this->assertNotNull($history);
        // 「JavaScript」「PHP」…「a」を含むのは JavaScript だけ（ほかのブログの行は出さない）
        $this->assertSame([$this->ids['h-js']], collect($history->rows()->items())->pluck('__id')->all());
        $this->assertSame(['base.id', 'base.changed_at'], array_map(fn ($item) => $item->key, $history->fixedItems()));
        $this->assertSame(['ID', '更新日時'], array_slice(array_column($history->columns(), 'heading'), 0, 2));
        // 「検索条件」は一覧と同じものに、最後に直近7日の更新日時（D-162-01）
        $this->assertSame($list->conditions() + ['更新日時' => '2026-11-29〜2026-12-05'], $history->conditions());

        // 一覧パネルの後ろに、履歴パネル（題名は「履歴」。D-184-01。検索条件・アイコンは DB → 設定だけ）
        $this->assertMatchesRegularExpression('#id="list-categories-panel".*id="list-categories-histories-panel"#s', $html);
        preg_match('#<section class="panel list-panel" id="list-categories-histories-panel">.*?</section>#s', $html, $panel);
        $this->assertStringContainsString('<span class="panel-title-text">履歴</span>', $panel[0]);
        $this->assertStringContainsString('<p class="list-conditions-title">検索条件</p>', $panel[0]);
        $this->assertStringContainsString('「a」を含む', $panel[0]);
        $this->assertStringNotContainsString('data-modal-mode="create"', $panel[0]);
        $this->assertSame(2, preg_match_all('#class="btn-secondary panel-icon-button#', $panel[0]));
        $this->assertStringContainsString('data-modal-open="list-categories-histories-settings"', $panel[0]);
        // 設定のポップアップの題名は「画面の名前 + パネルの名前 + 表示項目」（カテゴリ履歴表示項目。D-153-14・D-184-01）で、検索可の列を出さない
        preg_match('#<div id="list-categories-histories-settings".*?</form>#s', $html, $modal);
        $this->assertStringContainsString('カテゴリ履歴表示項目', $modal[0]);
        $this->assertStringNotContainsString('カテゴリの変更履歴一覧表示項目', $modal[0]);

        // 更新日時はリンクにしない（ID だけが履歴の詳細へのリンク）。最初は更新日時の降順で、見出しに ↓ を出す（D-153-14）
        $this->assertSame(['base.changed_at', 'desc'], $history->sort());
        $this->assertMatchesRegularExpression('#<th class="list-sortable"><a href="[^"]*h_sort=base\.changed_at&amp;h_dir=asc[^"]*"[^>]*>更新日時<span class="list-sort-icon" aria-label="降順">↓</span></a></th>#u', $panel[0]);
        $this->assertMatchesRegularExpression('#<td data-label="更新日時">[^<]*</td>#u', $panel[0]);
        // 昇順にしてから、もう一度押すと、最初の並び（降順。引数なし）に戻る
        $asc = $this->get(route('categories.index', ['h_sort' => 'base.changed_at', 'h_dir' => 'asc']))->viewData('list')->history();
        $this->assertSame(['base.changed_at', 'asc'], $asc->sort());
        $this->assertStringNotContainsString('h_sort', $asc->sortUrl($asc->item('base.changed_at')));
        $this->assertSame([$this->ids['h-js'], $this->ids['h-php'], $this->ids['h-basic']], collect($asc->rows()->items())->pluck('__id')->all());
        $this->assertStringNotContainsString('<th>検索可</th>', $modal[0]);

        // 条件なし：選択中のブログの3件を、更新日時の新しい順に
        $all = $this->get(route('categories.index'))->viewData('list')->history();
        $this->assertSame([$this->ids['h-basic'], $this->ids['h-php'], $this->ids['h-js']], collect($all->rows()->items())->pluck('__id')->all());
    }

    /**
     * DB のアイコン：一覧の検索条件を引き継いで、DB確認の一覧を開く（一覧パネルはカテゴリの、履歴パネルはカテゴリの変更履歴の一覧）
     */
    public function test_db_icons_carry_list_conditions(): void
    {
        $html = $this->get(route('categories.index', ['f' => ['base.name' => 'a']]))->assertOk()->getContent();

        preg_match('#<section class="panel list-panel" id="list-categories-panel">.*?<a href="([^"]+)" class="btn-secondary panel-icon-button panel-icon-link"#s', $html, $listLink);
        preg_match('#<section class="panel list-panel" id="list-categories-histories-panel">.*?<a href="([^"]+)" class="btn-secondary panel-icon-button panel-icon-link"#s', $html, $historyLink);

        // 一覧パネル → BlogOS の DB のカテゴリの一覧（JavaScript だけ）。引き継いだ条件は、開く先の同じ項目（name）の条件（D-153-16）
        $response = $this->get(html_entity_decode($listLink[1]))->assertOk();
        $list = $response->viewData('list');
        $this->assertSame([$this->ids['js']], collect($list->rows()->items())->pluck('__id')->all());
        $this->assertSame(['name' => '「a」を含む'], $list->conditions());
        // 条件パネルの name の欄に、引き継いだ値が入っている
        $response->assertSee('<input type="text" name="f[base.name]" value="a" placeholder="含む">', false);

        // 履歴パネル → BlogOS の DB のカテゴリの変更履歴の一覧（JavaScript の履歴だけ）。
        // 名前の「含む」は、変更履歴のテーブルから見たカテゴリ（category_id）を選ぶ条件（その条件に合うカテゴリ）にする
        $this->assertStringContainsString('/database/blogos-db/category_histories?', html_entity_decode($historyLink[1]));
        $response = $this->get(html_entity_decode($historyLink[1]))->assertOk();
        $list = $response->viewData('list');
        $this->assertSame([$this->ids['h-js']], collect($list->rows()->items())->pluck('__id')->all());
        $this->assertSame(['category_id' => 'JavaScript', 'changed_at' => '2026-11-29〜2026-12-05'], $list->conditions());
        $response->assertSee('<input type="hidden" name="f[category_id.name][]" value="' . $this->ids['js'] . '">', false);

        // 親カテゴリ（選択のポップアップ）は、変更履歴のテーブルから見た「カテゴリの親カテゴリ」の項目にする
        $parent = $this->get(route('categories.index', ['f' => ['parent_id.name' => [(string) $this->ids['js']]]]))->viewData('list');
        $carried = $this->get($parent->history()->carryUrl(route('database.blogos-db.index', ['table' => 'category_histories'])))->assertOk()->viewData('list');
        $this->assertSame([$this->ids['h-basic']], collect($carried->rows()->items())->pluck('__id')->all());
        $this->assertSame(['2026-11-29〜2026-12-05', 'JavaScript'], array_values($carried->conditions()));

        // DB確認の一覧（カテゴリ）にも履歴パネルを出し、その DB のアイコンも条件を引き継ぐ
        $dbList = $this->get(html_entity_decode($listLink[1]))->viewData('list');
        $this->assertSame([$this->ids['h-js']], collect($dbList->history()->rows()->items())->pluck('__id')->all());
        $nested = $dbList->history()->carryUrl(route('database.blogos-db.index', ['table' => 'category_histories']));
        $this->assertSame([$this->ids['h-js']], collect($this->get($nested)->assertOk()->viewData('list')->rows()->items())->pluck('__id')->all());

        // 条件がなければ、何も引き継がない（検索した印だけ）
        $this->assertSame(route('database.blogos-db.index', ['table' => 'categories']) . '?searched=1', $this->get(route('categories.index'))->viewData('list')->carryUrl(route('database.blogos-db.index', ['table' => 'categories'])));
    }

    /**
     * DB確認の画面でない画面の履歴パネルは、更新日時が直近7日（日本時間の日付で、今日を含む7日）の行だけ。
     * 「検索条件」に「更新日時：a〜b」を出し、DB のアイコンで開く DB確認の一覧にも引き継ぐ。DB確認の画面の履歴パネルは全ての行（D-162-01）
     */
    public function test_history_panel_shows_recent_seven_days_except_database_screens(): void
    {
        $add = fn (string $at) => DB::table('category_histories')->insertGetId([
            'blog_id' => $this->blog->id, 'category_id' => $this->ids['php'], 'change_set_id' => (string) Str::uuid(),
            'field' => 'slug', 'old_value' => null, 'new_value' => 'php', 'source' => 'wp_sync', 'changed_at' => Carbon::parse($at, 'UTC'),
        ]);
        // 日本時間 2026-11-29 0:00 ちょうどは入り、その1秒前は入らない
        $first = $add('2026-11-28 15:00:00');
        $old = $add('2026-11-28 14:59:59');

        $response = $this->get(route('categories.index'))->assertOk();
        $history = $response->viewData('list')->history();
        $this->assertSame([$this->ids['h-basic'], $this->ids['h-php'], $this->ids['h-js'], $first], collect($history->rows()->items())->pluck('__id')->all());
        $this->assertSame(['更新日時' => '2026-11-29〜2026-12-05'], $history->conditions());
        $this->assertSame([], $response->viewData('list')->conditions());

        // 履歴パネルの「検索条件」の表に、更新日時の行
        preg_match('#<section class="panel list-panel" id="list-categories-histories-panel">.*?</section>#s', $response->getContent(), $panel);
        $this->assertStringContainsString('<p class="list-conditions-title">検索条件</p>', $panel[0]);
        $this->assertStringContainsString('2026-11-29〜2026-12-05', $panel[0]);
        $this->assertStringContainsString('全 4<span class="num-unit">件</span>', $panel[0]);

        // DB のアイコン → DB確認のカテゴリの変更履歴の一覧も、同じ更新日時の条件（「検索条件」の表に changed_at として出る）
        $url = $history->carryUrl(route('database.blogos-db.index', ['table' => 'category_histories']));
        $carried = $this->get($url)->assertOk();
        $ids = collect($carried->viewData('list')->rows()->items())->pluck('__id')->sort()->values()->all();
        $this->assertSame(collect([$first, $this->ids['h-js'], $this->ids['h-php'], $this->ids['h-basic']])->sort()->values()->all(), $ids);
        $this->assertSame(['changed_at' => '2026-11-29〜2026-12-05'], $carried->viewData('list')->conditions());

        // DB確認の画面（BlogOS の DB のカテゴリ）の履歴パネルは、全ての行で、更新日時の条件を出さない
        $db = $this->get(route('database.blogos-db.index', ['table' => 'categories']))->assertOk()->viewData('list')->history();
        $this->assertNull($db->definition->recent());
        $this->assertContains($old, collect($db->rows()->items())->pluck('__id')->all());
        $this->assertArrayNotHasKey('更新日時', $db->conditions());
        $this->assertStringNotContainsString('changed_at', urldecode($db->carryUrl(route('database.blogos-db.index', ['table' => 'category_histories']))));
    }

    /**
     * 編集案の画面の「履歴」パネル（D-184-03）：共通の一覧パネルで、この編集案の直近7日の変更履歴だけを、更新日時の新しい順に出す。
     * 「検索条件」は編集案と更新日時。DB のアイコンは、編集案の変更履歴の DB確認の一覧を、この編集案と更新日時の条件で開く。設定は編集案一覧の履歴パネルと分ける
     */
    public function test_draft_screen_history_panel_uses_common_list_panel(): void
    {
        $draft = \App\Models\ArticleDraft::create(['uuid' => (string) Str::uuid(), 'blog_id' => $this->blog->id, 'target_type' => 'post', 'title_raw' => '新しい記事', 'state' => \App\Enums\DraftState::Editing]);
        $otherDraft = \App\Models\ArticleDraft::create(['uuid' => (string) Str::uuid(), 'blog_id' => $this->blog->id, 'target_type' => 'post', 'title_raw' => '別の記事', 'state' => \App\Enums\DraftState::Editing]);
        $add = fn (int $draftId, string $field, string $at) => DB::table('article_draft_histories')->insertGetId([
            'blog_id' => $this->blog->id, 'article_draft_id' => $draftId, 'change_set_id' => (string) Str::uuid(),
            'field' => $field, 'old_value' => '前', 'new_value' => '後', 'source' => 'blogos_manual', 'changed_at' => Carbon::parse($at, 'UTC'),
        ]);
        $older = $add($draft->id, 'title_raw', '2026-12-01 01:00:00');
        $newer = $add($draft->id, 'slug', '2026-12-04 01:00:00');
        $old = $add($draft->id, 'excerpt_raw', '2026-11-20 01:00:00');
        $add($otherDraft->id, 'title_raw', '2026-12-03 01:00:00');

        $response = $this->get(route('drafts.edit', ['id' => $draft->id]))->assertOk();
        $list = $response->viewData('historyList');
        $this->assertSame([$newer, $older], collect($list->rows()->items())->pluck('__id')->all());
        $this->assertSame(['編集案' => '#' . $draft->id, '更新日時' => '2026-11-29〜2026-12-05'], $list->conditions());
        $this->assertNotContains($old, collect($list->rows()->items())->pluck('__id')->all());

        $html = $response->getContent();
        $this->assertStringContainsString('<span class="panel-title-text">履歴</span>', $html);
        $this->assertStringNotContainsString('<h2>変更履歴</h2>', $html);
        $this->assertStringContainsString('編集案詳細履歴表示項目', $html);
        $this->assertStringContainsString('title="DB（変更履歴一覧）"', $html);
        $this->assertStringContainsString('全 2<span class="num-unit">件</span>', $html);

        // DB のアイコン → この編集案の、直近7日の履歴だけ
        $carried = $this->get($list->carryUrl(route('database.blogos-db.index', ['table' => 'article_draft_histories'])))->assertOk();
        $this->assertSame([$older, $newer], collect($carried->viewData('list')->rows()->items())->pluck('__id')->sort()->values()->all());

        // 設定は編集案一覧の履歴パネル（drafts.histories）と分ける
        $this->put(route('list-settings.update', ['key' => 'draft-histories']), ['settings' => json_encode([['key' => 'base.field', 'label' => null]])])->assertRedirect();
        $this->assertNotNull(SystemSetting::value('list_columns.draft-histories'));
        $this->assertNull(SystemSetting::value('list_columns.drafts.histories'));
    }

    /**
     * 変更履歴の表示項目の設定：外せない ID・更新日時は一番上に残し、検索可は付けない。設定は元の一覧ごと（list_columns.categories.histories）
     */
    public function test_history_settings_keep_fixed_items_and_save_per_list(): void
    {
        $this->put(route('list-settings.update', ['key' => 'categories.histories']), [
            'settings' => json_encode([['key' => 'base.field', 'label' => '列', 'search' => true], ['key' => 'base.changed_at', 'label' => null]]),
        ])->assertRedirect();

        $saved = json_decode(SystemSetting::value('list_columns.categories.histories'), true);
        $this->assertSame(['base.id', 'base.changed_at', 'base.field'], array_column($saved, 'key'));
        $this->assertSame([false, false, false], array_column($saved, 'search'));

        $this->put(route('list-settings.update', ['key' => 'database.blogos-db.categories.histories']), ['settings' => json_encode([])])->assertRedirect();
        $this->assertNotNull(SystemSetting::value('list_columns.database.blogos-db.categories.histories'));
        // 変更履歴のテーブルのない一覧の .histories は、ない
        $this->put(route('list-settings.update', ['key' => 'login-histories.histories']), ['settings' => json_encode([])])->assertNotFound();
    }

    /**
     * 変更履歴のテーブルのない一覧（履歴・記録そのものの一覧など）は、履歴パネルを出さない
     */
    public function test_lists_without_history_table_have_no_history_panel(): void
    {
        $html = $this->get(route('database.blogos-db.index', ['table' => 'category_histories']))->assertOk()->getContent();
        $this->assertStringNotContainsString('<span class="panel-title-text">履歴</span>', $html);
        $this->assertNull($this->get(route('login.histories.index'))->viewData('list')->history());
    }

    /**
     * 表の高さは15行（それより多い分は表の中でスクロール）。表の値がないセルは、薄い「-」（CSS と blogos.js。D-153-13）
     */
    public function test_table_height_and_empty_cells(): void
    {
        $js = file_get_contents(public_path('js/list-settings.js'));
        $this->assertStringContainsString('const ROWS = 15;', $js);
        $this->assertStringNotContainsString('> 20', $js);

        $css = file_get_contents(public_path('css/blogos.css'));
        $this->assertMatchesRegularExpression("#td:empty::after,\s*td\.cell-empty::after \{\s*content: '-';#", $css);
        $this->assertStringContainsString('cell-empty', file_get_contents(public_path('js/blogos.js')));
        $this->assertStringContainsString('td.cell-empty::after', file_get_contents(public_path('themes/ironman/css/components/table.css')));

        // 一覧の値がないセルは、中を空にして出す（CSS の :empty が「-」を出す）。親カテゴリのない行
        $html = $this->get(route('categories.index'))->getContent();
        $this->assertMatchesRegularExpression('#<td data-label="親カテゴリ"></td>#u', $html);
    }
}
