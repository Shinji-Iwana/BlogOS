<?php

namespace Tests\Feature\Articles;

use App\Models\ArticleKeyword;
use App\Models\ArticleManagement;
use App\Models\Blog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\DashboardLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 管理情報一覧・管理情報詳細（D-185）：共通の形（条件・一覧・履歴のパネル）、詳細の編集のポップアップ、詳細の「履歴」パネル、
 * メニューの「記事 → 管理情報」と、管理情報一覧の上の「管理情報の案の確認」。
 */
class ManagementScreensTest extends TestCase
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
        $this->blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true, 'quality_profile' => 'si-note']);
        $other = Blog::create(['home' => 'https://other.example.test', 'display_name' => 'Other Blog']);

        $this->ids['post'] = DB::table('posts')->insertGetId(['blog_id' => $this->blog->id, 'wordpress_id' => 100, 'title_raw' => 'PHP の入門', 'slug' => 'php', 'status' => 'publish']);
        $this->ids['page'] = DB::table('pages')->insertGetId(['blog_id' => $this->blog->id, 'wordpress_id' => 50, 'title_raw' => 'ロードマップ', 'slug' => 'roadmap', 'status' => 'publish']);
        $this->ids['deleted'] = DB::table('posts')->insertGetId(['blog_id' => $this->blog->id, 'wordpress_id' => 101, 'title_raw' => '消した記事', 'slug' => 'gone', 'status' => 'publish', 'wordpress_deleted_at' => now()]);
        $this->ids['none'] = DB::table('posts')->insertGetId(['blog_id' => $this->blog->id, 'wordpress_id' => 102, 'title_raw' => '未登録の記事', 'slug' => 'none', 'status' => 'publish']);
        $this->ids['other-post'] = DB::table('posts')->insertGetId(['blog_id' => $other->id, 'wordpress_id' => 100, 'title_raw' => '別のブログ', 'slug' => 'php', 'status' => 'publish']);

        $this->ids['m-post'] = ArticleManagement::create(['blog_id' => $this->blog->id, 'post_id' => $this->ids['post'], 'article_type' => 'acquisition', 'work_status' => 'needs_revision', 'memo' => 'メモの文'])->id;
        $this->ids['m-page'] = ArticleManagement::create(['blog_id' => $this->blog->id, 'page_id' => $this->ids['page'], 'work_status' => 'done'])->id;
        $this->ids['m-deleted'] = ArticleManagement::create(['blog_id' => $this->blog->id, 'post_id' => $this->ids['deleted']])->id;
        $this->ids['m-other'] = ArticleManagement::create(['blog_id' => $other->id, 'post_id' => $this->ids['other-post']])->id;
        ArticleKeyword::create(['blog_id' => $this->blog->id, 'post_id' => $this->ids['post'], 'keyword' => 'PHP 入門', 'keyword_type' => 'main']);
        ArticleKeyword::create(['blog_id' => $this->blog->id, 'post_id' => $this->ids['post'], 'keyword' => 'PHP とは', 'keyword_type' => 'sub']);
    }

    protected function selected(array $data = []): array
    {
        return array_merge(['selected_blog_id' => $this->blog->id], $data);
    }

    protected function history(string $management, string $field, string $at): int
    {
        return DB::table('article_management_histories')->insertGetId([
            'blog_id' => $this->blog->id, 'article_management_id' => $this->ids[$management], 'change_set_id' => (string) Str::uuid(),
            'field' => $field, 'old_value' => '前', 'new_value' => '後', 'source' => 'blogos_manual', 'changed_at' => Carbon::parse($at, 'UTC'),
        ]);
    }

    /**
     * メニューの「記事」：固定ページ → 管理情報 → カテゴリの順。「管理情報の案の確認」はメニューから外し、管理情報一覧の上のリンクにする（D-185-05）
     */
    public function test_menu_has_managements_and_suggestions_link_moves_to_list(): void
    {
        $articles = collect(DashboardLinks::GROUPS)->firstWhere('key', 'articles');
        $labels = array_column($articles['links'], 'label');
        $this->assertSame(['投稿', '固定ページ', '管理情報', 'カテゴリ'], array_slice($labels, 0, 4));
        $this->assertNotContains('管理情報の案の確認', $labels);
        $this->assertNotContains('management-suggestions.index', array_column($articles['links'], 'route'));

        $this->get(route('managements.index'))->assertOk()
            ->assertSee('<h1>管理情報一覧</h1>', false)
            ->assertSee('<a href="' . route('management-suggestions.index') . '">管理情報の案の確認</a>', false);
        // 管理情報の案の確認の上のリンクは、開く元の管理情報一覧
        $this->get(route('management-suggestions.index'))->assertOk()
            ->assertSee('<a href="' . route('managements.index') . '">管理情報一覧</a>', false);
    }

    /**
     * 管理情報一覧：選択中のブログの管理情報（WordPress で削除された記事の行は除く）。更新日時の新しい順。
     * 記事はタイトルで、記事の詳細へのリンク。ID は管理情報詳細へのリンク。一覧パネルの下に履歴パネル（直近7日）
     */
    public function test_list_shows_managements_of_selected_blog(): void
    {
        DB::table('article_managements')->where('id', $this->ids['m-page'])->update(['updated_at' => '2026-12-04 00:00:00']);
        DB::table('article_managements')->where('id', $this->ids['m-post'])->update(['updated_at' => '2026-12-01 00:00:00']);
        $recent = $this->history('m-post', 'work_status', '2026-12-03 01:00:00');
        $this->history('m-post', 'memo', '2026-11-20 01:00:00');

        $response = $this->get(route('managements.index'))->assertOk();
        $list = $response->viewData('list');
        $this->assertSame([$this->ids['m-page'], $this->ids['m-post']], collect($list->rows()->items())->pluck('__id')->all());

        $html = $response->getContent();
        $this->assertStringContainsString('<a href="' . route('managements.show', ['id' => $this->ids['m-post']]) . '">' . $this->ids['m-post'] . '</a>', $html);
        $this->assertStringContainsString('<a href="' . route('articles.show', ['type' => 'posts', 'id' => $this->ids['post']]) . '">PHP の入門</a>', $html);
        $this->assertStringContainsString('<a href="' . route('articles.show', ['type' => 'pages', 'id' => $this->ids['page']]) . '">ロードマップ</a>', $html);
        $this->assertStringContainsString('改修対象', $html);
        $this->assertStringContainsString('PHP 入門', $html);
        $this->assertStringNotContainsString('消した記事', $html);
        $this->assertStringNotContainsString('別のブログ', $html);
        $this->assertStringContainsString('title="DB（記事の管理情報一覧）"', $html);
        $this->assertStringContainsString('管理情報一覧表示項目', $html);
        // 履歴パネル：直近7日の行だけ。元の行は記事のタイトル
        $this->assertStringContainsString('<span class="panel-title-text">履歴</span>', $html);
        $this->assertStringContainsString('管理情報履歴表示項目', $html);
        $this->assertSame([$recent], collect($list->history()->rows()->items())->pluck('__id')->all());

        // 条件：種類（固定ページ）・記事（文字を含む）
        $this->assertSame([$this->ids['m-page']], collect($this->get(route('managements.index', ['f' => ['computed.kind' => ['pages']]]))->viewData('list')->rows()->items())->pluck('__id')->all());
        $this->assertSame([$this->ids['m-post']], collect($this->get(route('managements.index', ['f' => ['computed.article' => 'PHP']]))->viewData('list')->rows()->items())->pluck('__id')->all());
    }

    /**
     * 管理情報詳細：「詳細」パネル（編集・DB のアイコン）と、この管理情報の直近7日の「履歴」パネル。記事の詳細の管理情報のパネルはなくした
     */
    public function test_detail_shows_values_edit_popup_and_history_panel(): void
    {
        $older = $this->history('m-post', 'memo', '2026-12-01 01:00:00');
        $newer = $this->history('m-post', 'keywords', '2026-12-04 01:00:00');
        $old = $this->history('m-post', 'work_status', '2026-11-20 01:00:00');
        $this->history('m-page', 'work_status', '2026-12-03 01:00:00');

        $response = $this->get(route('managements.show', ['id' => $this->ids['m-post']]))->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('<h1>管理情報：PHP の入門</h1>', $html);
        $this->assertStringContainsString('<a href="' . route('managements.index') . '">管理情報一覧</a>', $html);
        $this->assertStringContainsString('<a href="' . route('articles.show', ['type' => 'posts', 'id' => $this->ids['post']]) . '">PHP の入門</a>', $html);
        $this->assertStringContainsString('data-modal-open="management-edit-modal" title="編集"', $html);
        $this->assertStringContainsString('title="DB（記事の管理情報詳細）"', $html);
        $this->assertStringContainsString('id="management-edit-modal"', $html);
        $this->assertStringContainsString('action="' . route('managements.update', ['id' => $this->ids['m-post']]) . '"', $html);
        $this->assertStringContainsString('メモの文', $html);
        // 記事種類は、si-note の記事種類の定義を選択肢にする（以前の記事の詳細の管理情報のパネルと同じ）
        $this->assertStringContainsString('親ロードマップ', $html);
        $this->assertStringContainsString('PHP とは', $html);

        $list = $response->viewData('historyList');
        $this->assertSame([$newer, $older], collect($list->rows()->items())->pluck('__id')->all());
        $this->assertNotContains($old, collect($list->rows()->items())->pluck('__id')->all());
        $this->assertSame(['管理情報' => '#' . $this->ids['m-post'], '更新日時' => '2026-11-29〜2026-12-05'], $list->conditions());
        $this->assertStringContainsString('<span class="panel-title-text">履歴</span>', $html);
        $this->assertStringContainsString('管理情報詳細履歴表示項目', $html);
        $this->assertStringContainsString('title="DB（変更履歴一覧）"', $html);

        // DB のアイコン → この管理情報の、直近7日の履歴だけ
        $carried = $this->get($list->carryUrl(route('database.blogos-db.index', ['table' => 'article_management_histories'])))->assertOk();
        $this->assertSame([$older, $newer], collect($carried->viewData('list')->rows()->items())->pluck('__id')->sort()->values()->all());

        // 設定は管理情報一覧の履歴パネル（managements.histories）と分ける
        $this->put(route('list-settings.update', ['key' => 'management-histories']), ['settings' => json_encode([['key' => 'base.field', 'label' => null]])])->assertRedirect();
        $this->assertNotNull(SystemSetting::value('list_columns.management-histories'));
        $this->assertNull(SystemSetting::value('list_columns.managements.histories'));

        // 記事の詳細：管理情報のパネルと管理情報の変更履歴のパネルはなく、上に管理情報詳細へのリンク
        $this->get(route('articles.show', ['type' => 'posts', 'id' => $this->ids['post']]))->assertOk()
            ->assertSee('<a href="' . route('managements.show', ['id' => $this->ids['m-post']]) . '">管理情報</a>', false)
            ->assertDontSee('<h2>管理情報</h2>', false)->assertDontSee('管理情報の変更履歴')->assertDontSee('管理情報を保存する');
        $this->get(route('articles.show', ['type' => 'pages', 'id' => $this->ids['page']]))->assertOk()
            ->assertSee('<a href="' . route('managements.show', ['id' => $this->ids['m-page']]) . '">管理情報</a>', false);

        // ほかのブログの管理情報は開けない
        $this->get(route('managements.show', ['id' => $this->ids['m-other']]))->assertNotFound();
    }

    /**
     * 編集のポップアップの「更新」：管理情報とキーワードを保存して詳細に戻る。入力の誤りは、ポップアップを開いたままにして中に出す（D-128-03）
     */
    public function test_update_from_edit_popup(): void
    {
        $this->from(route('managements.show', ['id' => $this->ids['m-post']]))
            ->put(route('managements.update', ['id' => $this->ids['m-post']]), $this->selected([
                '_form' => 'management-edit', 'article_type' => 'unknown_type', 'work_status' => 'done',
            ]))->assertSessionHasErrors('article_type');
        $this->get(route('managements.show', ['id' => $this->ids['m-post']]))->assertSee('data-modal-autoopen', false);

        $this->put(route('managements.update', ['id' => $this->ids['m-post']]), $this->selected([
            '_form' => 'management-edit', 'article_type' => 'acquisition', 'work_status' => 'in_progress',
            'main_keyword' => 'PHP 基本', 'sub_keywords' => "PHP とは\nPHP 使い方", 'memo' => '新しいメモ',
        ]))->assertRedirect(route('managements.show', ['id' => $this->ids['m-post']]))->assertSessionHas('status', '管理情報を更新しました。');

        $management = ArticleManagement::find($this->ids['m-post']);
        $this->assertSame('in_progress', $management->work_status->value);
        $this->assertSame('新しいメモ', $management->memo);
        $this->assertSame(['PHP 基本', 'PHP とは', 'PHP 使い方'], ArticleKeyword::where('post_id', $this->ids['post'])->orderBy('id')->pluck('keyword')->all());
        $this->assertTrue(DB::table('article_management_histories')->where('article_management_id', $this->ids['m-post'])->where('field', 'work_status')->exists());

        // ほかのブログの管理情報は更新できない
        $this->put(route('managements.update', ['id' => $this->ids['m-other']]), $this->selected(['work_status' => 'done']))->assertNotFound();
    }

    /**
     * 管理情報の行がない記事：記事の詳細の「管理情報を作る」で行を作り、管理情報詳細を開く（D-185-04）。アクティビティログは管理情報詳細を開く
     */
    public function test_create_from_article_and_activity_log_link(): void
    {
        $this->get(route('articles.show', ['type' => 'posts', 'id' => $this->ids['none']]))->assertOk()
            ->assertSee('form="management-create-form"', false)->assertSee('管理情報を作る');
        $this->post(route('articles.management.store', ['type' => 'posts', 'id' => $this->ids['none']]), $this->selected())->assertRedirect();
        $created = ArticleManagement::where('post_id', $this->ids['none'])->sole();
        $this->get(route('managements.show', ['id' => $created->id]))->assertOk()->assertSee('<h1>管理情報：未登録の記事</h1>', false);

        $this->get(route('activities.index'))->assertOk()->assertSee(route('managements.show', ['id' => $created->id]), false);
    }
}
