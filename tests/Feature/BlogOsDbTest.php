<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\User;
use App\Support\DatabaseTables;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * BlogOS の DB の全テーブルの一覧・詳細（D-80）
 */
class BlogOsDbTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_table_has_a_label(): void
    {
        $missing = array_values(array_filter(DatabaseTables::names(), fn ($table) => DatabaseTables::label($table) === null));

        $this->assertSame([], $missing, '日本語名のないテーブルがあります。App\Support\DatabaseTables の LABELS に足してください。');
    }

    /**
     * 全てのテーブルの全ての列に、説明がある（D-80-04。列を足したときは、App\Support\DatabaseColumns にも足す）
     */
    public function test_every_column_has_a_description(): void
    {
        $missing = [];
        foreach (DatabaseTables::names() as $table) {
            foreach (array_column(DatabaseTables::columns($table), 'name') as $column) {
                if (\App\Support\DatabaseColumns::describe($table, $column) === null) {
                    $missing[] = "{$table}.{$column}";
                }
            }
        }

        $this->assertSame([], $missing, '説明のない列があります。App\Support\DatabaseColumns に足してください。');
    }

    public function test_list_and_detail_show_records_like_wordpress_data_pages(): void
    {
        $user = User::factory()->create(['name' => '管理者']);
        $this->actingAs($user);
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $other = Blog::create(['home' => 'https://other.example.test', 'display_name' => 'Other Blog', 'is_selected' => false]);
        $old = DB::table('sync_runs')->insertGetId(['blog_id' => $blog->id, 'trigger' => 'manual', 'status' => 'succeeded', 'message' => '古い同期', 'started_at' => now(), 'triggered_by' => $user->id]);
        $new = DB::table('sync_runs')->insertGetId(['blog_id' => $blog->id, 'trigger' => 'manual', 'status' => 'succeeded', 'message' => '新しい同期', 'started_at' => now()]);
        DB::table('sync_runs')->insert(['blog_id' => $other->id, 'trigger' => 'manual', 'status' => 'succeeded', 'message' => 'ほかのブログの同期', 'started_at' => now()]);
        DB::table('sync_run_resources')->insert(['sync_run_id' => $old, 'resource_type' => 'posts', 'status' => 'succeeded']);

        // 一覧：新しい順。選択中のブログの分だけ。長い文章（message）は一覧に出さない
        $this->get(route('database.blogos-db.index', ['table' => 'sync_runs']))->assertOk()
            // 見出しの左に、BlogOS の DB の画面のアイコン（ツールチップなし。D-135-01）
            ->assertSee('<h1><span class="page-title-icon" data-db-title-icon="blogos" aria-hidden="true">', false)
            ->assertSee('</svg></span>WordPressとの同期の記録（sync_runs）</h1>', false)
            // 「条件」パネルと「一覧」パネル（以前は「レコード」。D-146-02）。選択中のブログで絞ることは、一覧のパネルの一番上の「絞り込み条件」の表に出す（D-146-01）
            ->assertSee('<span class="panel-title-text">条件</span>', false)
            ->assertDontSee('<h2>レコード</h2>', false)
            ->assertDontSee('どのブログにも属さない行を出します。')
            ->assertSeeInOrder(['<span class="panel-title-text">一覧</span>', '<p>絞り込み条件</p>', '<tr><th>blog_id</th><td>' . $blog->id . '（Example Blog）の行と、どのブログにも属さない行</td><td class="filter-clear"></td></tr>', '<p>表示件数：'], false)
            ->assertSee('（id降順）')
            ->assertSeeInOrder(['>' . $new . '</a>', '>' . $old . '</a>'], false)
            ->assertDontSee('<th>message</th>', false)
            ->assertSee('<th>status</th>', false);
        $this->assertSame(2, $this->get(route('database.blogos-db.index', ['table' => 'sync_runs']))->viewData('records')->total());

        // 詳細：全ての列と、外部キーの値の横に「（リンク）」。関連のパネルに、この記録を指している行の件数
        $this->get(route('database.blogos-db.show', ['table' => 'sync_runs', 'id' => $old]))->assertOk()
            ->assertSee('<h1><span class="page-title-icon" data-db-title-icon="blogos"', false)
            ->assertSee('古い同期')
            ->assertSee('（<a href="' . route('database.blogos-db.show', ['table' => 'blogs', 'id' => $blog->id]) . '">Example Blog #' . $blog->id . '</a>）', false)
            ->assertSee('（<a href="' . route('database.blogos-db.show', ['table' => 'users', 'id' => $user->id]) . '">管理者 #' . $user->id . '</a>）', false)
            ->assertSeeInOrder(['<h2>関連', '同期の対象ごとの結果（sync_run_resources）', 'sync_run_id', '>1</a>'], false)
            ->assertDontSee('<span class="panel-title-text">変更履歴</span>', false);

        // 関連の件数から開く一覧は、その行に絞る
        $this->get(route('database.blogos-db.index', ['table' => 'sync_run_resources', 'column' => 'sync_run_id', 'value' => $old]))->assertOk()
            // 条件ごとの「解除」（「絞り込む」と同じ見た目のボタン）。その条件を外した一覧を開く（D-147-01）。以前の「絞り込みを解除する」のリンクはない
            ->assertSee('<tr><th>sync_run_id</th><td>' . $old . '（WordPressとの同期の記録）</td><td class="filter-clear"><form method="GET" action="' . route('database.blogos-db.index', ['table' => 'sync_run_resources']) . '"><button type="submit" class="btn-secondary">解除</button></form></td></tr>', false)
            ->assertDontSee('絞り込みを解除する')
            // 関連のパネルからの絞り込みでは、ブログで絞らない
            ->assertDontSee('<tr><th>blog_id</th>', false);
        // 文字で絞り込んだときは、その文字も出す
        $this->get(route('database.blogos-db.index', ['table' => 'sync_runs', 'q' => 'manual']))->assertOk()
            ->assertSeeInOrder(['<tr><th>blog_id</th>', '<tr><th>文字（'], false)
            ->assertSee('<td>manual</td>', false);
        // ブログで絞らないテーブル・条件のない一覧は、「絞り込み条件」を出さない（どの行を出しているかの補足は「条件」パネル）
        $this->get(route('database.blogos-db.index', ['table' => 'users']))->assertOk()
            ->assertDontSee('<p>絞り込み条件</p>', false)
            ->assertSee('ブログの列（blog_id）を持たないテーブルのため');

        // どのテーブルの一覧も XServer情報の DB の一覧から開くため「XServer情報へ」を出す（D-131-02）。取り込んだ WordPress のデータのテーブル（投稿など）も同じ（D-97-03・D-131-01）
        $this->get(route('database.blogos-db.index', ['table' => 'sync_runs']))->assertSee('<p><a href="' . route('server.index') . '">XServer情報へ</a></p>', false)->assertDontSee('XServer情報に戻る');
        $this->get(route('database.blogos-db.index', ['table' => 'posts', 'column' => 'id', 'value' => 1]))->assertOk()->assertSee('XServer情報へ');

        // 存在しないテーブル・行は 404
        $this->get(route('database.blogos-db.index', ['table' => 'no_such_table']))->assertNotFound();
        $this->get(route('database.blogos-db.show', ['table' => 'sync_runs', 'id' => 999999]))->assertNotFound();
    }

    public function test_secret_values_are_masked(): void
    {
        $user = User::factory()->create(['password' => 'secret-password']);
        $this->actingAs($user);

        $content = $this->get(route('database.blogos-db.show', ['table' => 'users', 'id' => $user->id]))->assertOk()
            ->assertSee('****（パスワードのハッシュを保存）')
            ->getContent();
        $this->assertStringNotContainsString((string) DB::table('users')->where('id', $user->id)->value('password'), $content);

        $this->get(route('database.blogos-db.index', ['table' => 'users']))->assertOk()->assertSee('****（パスワードのハッシュを保存）');
    }

    public function test_blogs_show_all_blogs_and_history(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        Blog::create(['home' => 'https://other.example.test', 'display_name' => 'Other Blog', 'is_selected' => false]);
        DB::table('blog_histories')->insert(['blog_id' => $blog->id, 'change_set_id' => 'set-1', 'field' => 'display_name', 'old_value' => '旧名', 'new_value' => 'Example Blog', 'source' => 'blogos_manual', 'user_id' => $user->id, 'changed_at' => now()]);

        // ブログは、選択中のブログによらず全て出す
        $this->get(route('database.blogos-db.index', ['table' => 'blogs']))->assertOk()->assertSee('Example Blog')->assertSee('Other Blog')
            ->assertSee('ブログの列（blog_id）を持たないテーブルのため、選択中のブログによらず、全ての行を出します。');
        $this->get(route('database.blogos-db.index', ['table' => 'blog_settings']))->assertOk()
            ->assertSee('ブログの情報のテーブルのため、選択中のブログによらず、全てのブログの行を出します。');
        $this->get(route('wordpress.records.index', ['table' => 'posts']))->assertOk()
            ->assertSee('選択中のブログ（Example Blog）の行を出します（WordPress側で削除済みの行も含みます）。');

        // 変更履歴のパネル（履歴のテーブルは、関連のパネルには出さない）
        $this->get(route('database.blogos-db.show', ['table' => 'blogs', 'id' => $blog->id]))->assertOk()
            ->assertSeeInOrder(['<span class="panel-title-text">変更履歴</span>', '旧名'], false)
            // アコーディオンの題名の項目は「 / 」でつなぐ（D-114-01）。変更の元は日本語の名前（D-134-03）
            ->assertSee(' / BlogOS の画面での手動の編集 / display_name</summary>', false)
            ->assertDontSee('ブログの変更履歴（blog_histories）');
    }

    /**
     * 取り込んだ WordPress のデータの11テーブルの詳細にも変更履歴パネルを出し、関連パネルには変更履歴の行を出さない（D-134-01）。
     * 題名の右端の DB のアイコンは、このレコードに絞った変更履歴一覧を開く（D-134-02）。アコーディオンを開くと、変更履歴の全ての項目を出す
     */
    public function test_history_panel_with_db_icon(): void
    {
        $this->actingAs(User::factory()->create());
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $post = \App\Models\Post::create(['blog_id' => $blog->id, 'wordpress_id' => 1, 'title_raw' => 'はじめての記事', 'status' => 'publish', 'link' => 'https://blog.example.test/1.html']);
        DB::table('post_histories')->insert(['post_id' => $post->id, 'blog_id' => $blog->id, 'change_set_id' => 'set-1', 'field' => 'title_raw', 'old_value' => '古い題名', 'new_value' => 'はじめての記事', 'source' => 'wp_sync', 'changed_at' => now()]);
        $listUrl = route('database.blogos-db.index', ['table' => 'post_histories', 'column' => 'post_id', 'value' => $post->id]);

        $this->get(route('database.blogos-db.show', ['table' => 'posts', 'id' => $post->id]))->assertOk()
            ->assertSeeInOrder(['<span class="panel-title-text">変更履歴</span>', 'href="' . e($listUrl) . '"', 'title="DB（変更履歴一覧）"', '表示件数：1件'], false)
            ->assertSee(' / 同期で取り込んだ WordPress 側の変更 / title_raw</summary>', false)
            ->assertSeeInOrder(['change_set_id', 'set-1', 'field', 'title_raw', 'old_value', '古い題名', 'new_value', 'source', 'wp_sync', 'changed_at'], false)
            ->assertDontSee('（post_histories）');

        // DB のアイコンで開く一覧は、その投稿の変更履歴に絞る
        $this->get($listUrl)->assertOk()->assertSee('<tr><th>post_id</th><td>' . $post->id . '（はじめての記事）</td><td class="filter-clear"><form method="GET" action="', false);

        // 履歴のテーブルのない詳細には、変更履歴パネルも DB のアイコンも出さない
        $this->get(route('database.blogos-db.show', ['table' => 'users', 'id' => auth()->id()]))->assertOk()
            ->assertDontSee('DB（変更履歴一覧）');
    }

    /**
     * 外部キーの定義のない、ほかのテーブルの行を指す列も、詳細の値の横に「（名前 #ID）」でつながる先を出す（D-130-01）
     */
    public function test_logical_keys_show_links_like_foreign_keys(): void
    {
        // 決めた列とつながる先の列は、全て DB にある
        $logical = (new \ReflectionClassConstant(DatabaseTables::class, 'LOGICAL_KEYS'))->getValue();
        foreach ($logical as $table => $columns) {
            foreach ($columns as $column => [$target, $key]) {
                $this->assertTrue(DatabaseTables::hasColumn($table, $column), "{$table}.{$column}");
                $this->assertTrue(DatabaseTables::hasColumn($target, $key), "{$target}.{$key}");
                $this->assertArrayNotHasKey($column, DatabaseTables::foreignKeys($table), "{$table}.{$column} は外部キー");
            }
        }

        $this->actingAs(User::factory()->create());
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $other = Blog::create(['home' => 'https://other.example.test', 'display_name' => 'Other Blog']);
        // 別のブログの同じ slug は使わない（つながる先は、元の行と同じブログで探す）
        \App\Models\Status::create(['blog_id' => $other->id, 'slug' => 'publish', 'name' => '別のブログ']);
        $status = \App\Models\Status::create(['blog_id' => $blog->id, 'slug' => 'publish', 'name' => '公開済み']);
        $type = \App\Models\Type::create(['blog_id' => $blog->id, 'slug' => 'post', 'name' => '投稿', 'taxonomies' => ['category', 'unknown_tax']]);
        $taxonomy = \App\Models\Taxonomy::create(['blog_id' => $blog->id, 'slug' => 'category', 'name' => 'カテゴリー', 'types' => ['post']]);
        $post = \App\Models\Post::create(['blog_id' => $blog->id, 'wordpress_id' => 1, 'title_raw' => 'はじめての記事', 'status' => 'publish', 'type' => 'post', 'link' => 'https://blog.example.test/1.html']);
        $link = fn (string $table, int $id, string $text) => '<a href="' . DatabaseTables::recordUrl($table, $id) . '">' . $text . ' #' . $id . '</a>';

        $this->get(route('database.blogos-db.show', ['table' => 'posts', 'id' => $post->id]))->assertOk()
            ->assertSee('（' . $link('statuses', $status->id, '公開済み') . '）', false)
            ->assertSee('（' . $link('types', $type->id, '投稿') . '）', false)
            ->assertDontSee('別のブログ #');
        // 値が一覧（JSON）の列は、1つずつ「 / 」でつなぐ（D-132-02）。ない値は「値（記録にない）」（リンクなし）
        $this->get(route('database.blogos-db.show', ['table' => 'types', 'id' => $type->id]))->assertOk()
            ->assertSee('（' . $link('taxonomies', $taxonomy->id, 'カテゴリー') . ' / unknown_tax（記録にない））', false);
        $this->get(route('database.blogos-db.show', ['table' => 'taxonomies', 'id' => $taxonomy->id]))->assertOk()
            ->assertSee('（' . $link('types', $type->id, '投稿') . '）', false);
    }

    /**
     * 説明に「値：意味」で書いた決まった値は、値の横に「（日本語の名前）」を出す（D-133-01・D-133-02）
     */
    public function test_fixed_values_show_names_from_descriptions(): void
    {
        // 全ての説明で、読み取った名前に別の「値：」が混ざらない（説明を「（値：意味、値：意味）」の形で書いている）
        $descriptions = [];
        foreach (DatabaseTables::names() as $table) {
            foreach (DatabaseTables::columns($table) as $column) {
                $descriptions["{$table}.{$column['name']}"] = \App\Support\DatabaseColumns::describe($table, $column['name']);
            }
        }
        foreach ((new \ReflectionClassConstant(\App\Support\WordPressDatabaseTables::class, 'COLUMNS'))->getValue() as $core => $columns) {
            foreach ($columns as $column => $text) {
                $descriptions["wp_{$core}.{$column}"] = $text;
            }
        }
        foreach ($descriptions as $key => $text) {
            foreach (\App\Support\ValueLabels::parse($text) as $value => $label) {
                $this->assertStringNotContainsString('：', $label, "{$key} の {$value}");
            }
        }

        // 読み方：括弧の中はそのまま、括弧の外の「。」より後ろは外す、JSON の一覧は「 / 」でつなぐ、説明にない値は出さない
        $this->assertSame('親に従う（添付先の投稿の状態を使う）', \App\Support\ValueLabels::label(\App\Support\DatabaseColumns::describe('media', 'status'), 'inherit'));
        $this->assertSame('持てる', \App\Support\ValueLabels::label(\App\Support\DatabaseColumns::describe('taxonomies', 'hierarchical'), '1'));
        $this->assertSame('自然検索', \App\Support\ValueLabels::label(\App\Support\DatabaseColumns::describe('google_analytics_page_channel_daily', 'channel_group'), 'Organic Search'));
        $this->assertSame('管理者 / 編集者', \App\Support\ValueLabels::label(\App\Support\DatabaseColumns::describe('authors', 'roles'), '["administrator","editor"]'));
        $this->assertNull(\App\Support\ValueLabels::label(\App\Support\DatabaseColumns::describe('posts', 'comment_status'), 'unknown'));

        // 詳細の画面：つながる先のない列は「値 （日本語の名前）」。つながる先がある列（status）は、名前を重ねない
        $this->actingAs(User::factory()->create());
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        \App\Models\Status::create(['blog_id' => $blog->id, 'slug' => 'publish', 'name' => '公開済み']);
        $post = \App\Models\Post::create(['blog_id' => $blog->id, 'wordpress_id' => 1, 'title_raw' => 'はじめての記事', 'status' => 'publish', 'comment_status' => 'open', 'ping_status' => 'closed', 'sticky' => 0, 'link' => 'https://blog.example.test/1.html']);
        $this->get(route('database.blogos-db.show', ['table' => 'posts', 'id' => $post->id]))->assertOk()
            ->assertSeeInOrder(['comment_status', 'open', '（受け付ける）', 'ping_status', 'closed', '（受け付けない）'], false)
            ->assertSeeInOrder(['sticky', '0', '（しない）'], false)
            ->assertDontSee('（公開済み）');
    }

    /**
     * BlogOS の DB のテーブルの画面のパネルの中のリンクは、取り込んだ WordPress のデータの11テーブルの行も、BlogOS の DB のテーブルの画面へ移る（D-130-02）
     */
    public function test_links_in_panels_stay_in_blogos_db_pages(): void
    {
        $this->actingAs(User::factory()->create());
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $status = \App\Models\Status::create(['blog_id' => $blog->id, 'slug' => 'publish', 'name' => '公開済み']);
        $post = \App\Models\Post::create(['blog_id' => $blog->id, 'wordpress_id' => 1, 'title_raw' => 'はじめての記事', 'status' => 'publish', 'link' => 'https://blog.example.test/1.html']);
        $historyId = DB::table('post_histories')->insertGetId(['post_id' => $post->id, 'blog_id' => $blog->id, 'change_set_id' => (string) \Illuminate\Support\Str::uuid(), 'field' => 'status', 'old_value' => 'draft', 'new_value' => 'publish', 'source' => 'sync', 'changed_at' => now()]);

        $pages = [
            $this->get(route('database.blogos-db.index', ['table' => 'posts']))->assertOk()->getContent(),
            $this->get(route('database.blogos-db.show', ['table' => 'posts', 'id' => $post->id]))->assertOk()->getContent(),
            $this->get(route('database.blogos-db.show', ['table' => 'statuses', 'id' => $status->id]))->assertOk()->getContent(),
            $this->get(route('database.blogos-db.show', ['table' => 'post_histories', 'id' => $historyId]))->assertOk()->getContent(),
        ];
        foreach ($pages as $html) {
            // 取り込んだ WordPress のデータの画面（/wordpress/records/…。D-136-01）へのリンクがない
            $this->assertStringNotContainsString('href="' . url('/wordpress/records') . '/', $html);
        }
        $this->assertStringContainsString('<a href="' . route('database.blogos-db.show', ['table' => 'posts', 'id' => $post->id]) . '">' . $post->id . '</a>', $pages[0]);
        // URL は /database/blogos-db/…（D-132-01）。詳細の上のリンクは「（テーブルの日本語名）一覧へ」（D-132-03）
        $this->assertSame(url('/database/blogos-db/posts/' . $post->id), route('database.blogos-db.show', ['table' => 'posts', 'id' => $post->id]));
        $this->assertSame(url('/database/blogos-db/posts'), route('database.blogos-db.index', ['table' => 'posts']));
        $this->assertStringContainsString('<p><a href="' . route('database.blogos-db.index', ['table' => 'posts']) . '">投稿一覧へ</a></p>', $pages[1]);
        $this->assertStringNotContainsString('一覧に戻る', $pages[1]);
        $this->assertStringContainsString('（<a href="' . route('database.blogos-db.show', ['table' => 'statuses', 'id' => $status->id]) . '">公開済み #' . $status->id . '</a>）', $pages[1]);
        $this->assertStringContainsString('<a href="' . route('database.blogos-db.show', ['table' => 'posts', 'id' => $post->id]) . '">はじめての記事 #' . $post->id . '</a>', $pages[3]);
    }

    /**
     * URL の値は、どの画面でもリンクにし、別のタブで開く（D-113-01）
     */
    public function test_url_values_are_links_that_open_in_a_new_tab(): void
    {
        $this->actingAs(User::factory()->create());
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $link = '<a href="https://blog.example.test" target="_blank" rel="noopener">https://blog.example.test</a>';

        // DB の確認の画面（一覧・詳細）と、管理の画面（ブログ一覧・ブログ詳細）で、同じ出し方
        $this->get(route('database.blogos-db.index', ['table' => 'blogs']))->assertOk()->assertSee($link, false);
        $this->get(route('database.blogos-db.show', ['table' => 'blogs', 'id' => $blog->id]))->assertOk()->assertSee($link, false);
        $this->get(route('blogs.index'))->assertOk()->assertSee($link, false);
        $this->get(route('blogs.show', ['id' => $blog->id]))->assertOk()->assertSee($link, false);

        // URL でない値・秘密の値は、リンクにしない。長い URL は、見せる文字だけを縮め、リンク先は元の URL のまま
        $this->assertSame('Example Blog', (string) \App\Support\UrlLink::html('Example Blog'));
        $this->assertSame('/path?a=1&amp;b=2', (string) \App\Support\UrlLink::html('/path?a=1&b=2'));
        $this->assertSame('javascript:alert(1)', (string) \App\Support\UrlLink::html('javascript:alert(1)'));
        $this->assertSame('https://a.test x', (string) \App\Support\UrlLink::html('https://a.test x'));
        $this->assertSame('', (string) \App\Support\UrlLink::html(null));
        $long = 'https://example.test/' . str_repeat('a', 100);
        $this->assertSame('<a href="' . $long . '" target="_blank" rel="noopener">' . \Illuminate\Support\Str::limit($long, 80) . '</a>', (string) \App\Support\UrlLink::html($long, 80));
        $this->assertSame('<a href="https://a.test/?q=1&amp;r=2" target="_blank" rel="noopener">https://a.test/?q=1&amp;r=2</a>', (string) \App\Support\UrlLink::html('https://a.test/?q=1&r=2'));
        $this->assertSame('https://a.test/&quot;&gt;', (string) \App\Support\UrlLink::html('https://a.test/">'));
    }

    public function test_server_page_links_every_table(): void
    {
        $this->actingAs(User::factory()->create());
        // 取り込んだ WordPress のデータの11テーブルは、ブログを選んでいるときにリンクになる
        Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);

        // テーブルの一覧は50件ずつのため、全ページをつないで見る（D-98-01）
        $html = $this->serverPageWithAllTables()
            ->assertSee('<a href="' . route('database.blogos-db.index', ['table' => 'sync_runs']) . '">WordPressとの同期の記録</a>（sync_runs）', false)
            ->getContent();

        // 全てのテーブルの一覧に、XServer情報から行ける（D-110-01）。取り込んだ WordPress のデータの11テーブルも、BlogOS の DB のテーブルの一覧を開く（D-131-01）
        $missing = array_values(array_filter(DatabaseTables::names(), fn ($table) => ! str_contains($html, 'href="' . e(DatabaseTables::listUrl($table)) . '"')));
        $this->assertStringNotContainsString('href="' . url('/wordpress/records') . '/', $html);
        $this->assertSame([], $missing, 'XServer情報の DB の一覧から行けないテーブルがあります。');
    }

    /**
     * 全てのテーブルに、一覧と詳細がある（D-110-01）。
     * 詳細は、行を決める番号（主キー）が1列のときに開ける。テーブルを足すときは、主キーを1列にする
     */
    public function test_every_table_has_a_detail_page(): void
    {
        $missing = array_values(array_filter(DatabaseTables::names(), fn ($table) => DatabaseTables::primaryKey($table) === null));

        $this->assertSame([], $missing, '詳細を開けないテーブル（主キーが1列でない）があります。主キーを1列にしてください。');
    }

    /**
     * URL 用の文字（%E3… の形）の値（スラッグ・URL など）は、詳細の値の下に「（読める形：…）」を出す（D-140-01）
     */
    public function test_encoded_values_show_readable_form(): void
    {
        $this->actingAs(User::factory()->create());
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $post = \App\Models\Post::create(['blog_id' => $blog->id, 'wordpress_id' => 1, 'title_raw' => 'データベースとは', 'status' => 'publish', 'slug' => '%e3%83%87%e3%83%bc%e3%82%bf', 'link' => 'https://blog.example.test/%e3%83%87%e3%83%bc%e3%82%bf.html']);

        $this->get(route('database.blogos-db.show', ['table' => 'posts', 'id' => $post->id]))->assertOk()
            ->assertSeeInOrder(['slug', '%e3%83%87%e3%83%bc%e3%82%bf', '（読める形：データ）'], false)
            ->assertSee('（読める形：https://blog.example.test/データ.html）', false)
            // 読める形に戻しても同じ値には出さない
            ->assertDontSee('（読める形：publish）', false);
        $this->get(route('wordpress.records.show', ['table' => 'posts', 'id' => $post->id]))->assertOk()
            ->assertSee('（読める形：データ）', false)
            ->assertSee('（読める形：https://blog.example.test/データ.html）', false);
    }

    /**
     * WordPress 側の値（wordpress_id など）は、値の横に、WordPress の DB のその行への「（名前 #ID）」のリンクを出す（D-138-01）。
     * WordPress の DB は、行のブログの DB（options の home がブログの URL と同じもの）。見えないとき・値が 0 のときは、リンクを出さない
     */
    public function test_wordpress_values_link_to_wordpress_db(): void
    {
        // 決めた列は、全て DB にある
        $keys = (new \ReflectionClassConstant(DatabaseTables::class, 'WORDPRESS_KEYS'))->getValue();
        foreach ($keys as $table => $columns) {
            foreach (array_keys($columns) as $column) {
                $this->assertTrue(DatabaseTables::hasColumn($table, $column), "{$table}.{$column}");
            }
        }

        $s = 'blogos_testing_wplinks';
        try {
            DB::statement("create database if not exists `{$s}`");
        } catch (\Throwable) {
            $this->markTestSkipped('テスト用の DB を作れない');
        }
        try {
            DB::statement("create table `{$s}`.`wp_options` (option_id bigint unsigned primary key auto_increment, option_name varchar(191), option_value longtext, autoload varchar(20))");
            DB::statement("create table `{$s}`.`wp_users` (ID bigint unsigned primary key, user_login varchar(60), display_name varchar(250))");
            DB::statement("create table `{$s}`.`wp_posts` (ID bigint unsigned primary key, post_author bigint unsigned, post_title text, post_type varchar(20), post_parent bigint unsigned)");
            DB::statement("create table `{$s}`.`wp_terms` (term_id bigint unsigned primary key, name varchar(200), slug varchar(200), term_group bigint)");
            DB::table("{$s}.wp_options")->insert(['option_name' => 'home', 'option_value' => 'https://blog.example.test', 'autoload' => 'yes']);
            DB::table("{$s}.wp_users")->insert(['ID' => 5, 'user_login' => 'admin', 'display_name' => '管理人']);
            DB::table("{$s}.wp_posts")->insert([
                ['ID' => 100, 'post_author' => 5, 'post_title' => 'はじめての記事', 'post_type' => 'post', 'post_parent' => 0],
                ['ID' => 903, 'post_author' => 5, 'post_title' => 'アイキャッチ', 'post_type' => 'attachment', 'post_parent' => 100],
            ]);
            DB::table("{$s}.wp_terms")->insert([['term_id' => 3, 'name' => 'JavaScript', 'slug' => 'js', 'term_group' => 0], ['term_id' => 7, 'name' => 'DOM', 'slug' => 'dom', 'term_group' => 0]]);

            $this->actingAs(User::factory()->create());
            $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
            $post = \App\Models\Post::create(['blog_id' => $blog->id, 'wordpress_id' => 100, 'title_raw' => 'はじめての記事', 'status' => 'publish', 'link' => 'https://blog.example.test/1.html', 'wordpress_author_id' => 5, 'wordpress_featured_media_id' => 903]);
            $wpShow = fn (string $table, int $id) => route('database.wordpress-db.show', ['schema' => $s, 'table' => $table, 'id' => $id]);

            // 投稿の詳細：wordpress_id・wordpress_author_id・wordpress_featured_media_id の横に、WordPress の DB の行へのリンク
            $this->get(route('database.blogos-db.show', ['table' => 'posts', 'id' => $post->id]))->assertOk()
                ->assertSeeInOrder(['wordpress_id', '100', '（<a href="' . $wpShow('wp_posts', 100) . '">はじめての記事 #100</a>）'], false)
                ->assertSeeInOrder(['wordpress_author_id', '5', '（<a href="' . $wpShow('wp_users', 5) . '">管理人 #5</a>）'], false)
                ->assertSeeInOrder(['wordpress_featured_media_id', '903', '（<a href="' . $wpShow('wp_posts', 903) . '">アイキャッチ #903</a>）'], false);

            // 一覧の値（編集案のカテゴリ）・種類で決まる値（反映記録・同期の問題）・行がないもの・0・WordPress の DB が見えないブログ
            $row = ['blog_id' => $blog->id];
            $this->assertSame([['text' => 'JavaScript #3', 'url' => $wpShow('wp_terms', 3)], ['text' => 'DOM #7', 'url' => $wpShow('wp_terms', 7)]], DatabaseTables::linksFor('article_drafts', 'wordpress_category_ids', '[3,7]', $row));
            $this->assertSame([['text' => 'アイキャッチ #903', 'url' => $wpShow('wp_posts', 903)]], DatabaseTables::linksFor('wordpress_push_operations', 'wordpress_id', 903, $row + ['resource_type' => 'media']));
            $this->assertSame([['text' => 'JavaScript #3', 'url' => $wpShow('wp_terms', 3)]], DatabaseTables::linksFor('sync_issues', 'resource_key', '3', $row + ['resource_type' => 'categories']));
            $this->assertSame([], DatabaseTables::linksFor('sync_issues', 'resource_key', 'some-slug', $row + ['resource_type' => 'statuses']));
            $this->assertSame([['text' => '999（記録にない）', 'url' => null]], DatabaseTables::linksFor('media', 'wordpress_post_id', 999, $row));
            $this->assertSame([], DatabaseTables::linksFor('media', 'wordpress_post_id', 0, $row));
            $other = Blog::create(['home' => 'https://other.example.test', 'display_name' => 'Other Blog']);
            $this->assertSame([], DatabaseTables::linksFor('posts', 'wordpress_id', 100, ['blog_id' => $other->id]));
        } finally {
            DB::statement("drop database if exists `{$s}`");
        }
    }

    /**
     * 指定した行と、その子・孫に絞る（branch。親子をたどる列のあるテーブルだけ。カテゴリ一覧で親カテゴリを絞り込んだときの DB のアイコンから開く。D-146-01）
     */
    public function test_branch_filter_for_tree_tables(): void
    {
        $this->actingAs(User::factory()->create());
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $root = DB::table('categories')->insertGetId(['blog_id' => $blog->id, 'wordpress_id' => 10, 'name' => 'JavaScript', 'slug' => 'js']);
        $child = DB::table('categories')->insertGetId(['blog_id' => $blog->id, 'wordpress_id' => 11, 'name' => '基礎', 'slug' => 'js-basic', 'parent_id' => $root]);
        $grandchild = DB::table('categories')->insertGetId(['blog_id' => $blog->id, 'wordpress_id' => 12, 'name' => '変数', 'slug' => 'js-var', 'parent_id' => $child]);
        $other = DB::table('categories')->insertGetId(['blog_id' => $blog->id, 'wordpress_id' => 1, 'name' => '未分類', 'slug' => 'uncategorized']);

        $this->assertSame('parent_id', \App\Support\DatabaseTables::treeColumn('categories'));
        $this->assertNull(\App\Support\DatabaseTables::treeColumn('sync_runs'));

        $response = $this->get(route('database.blogos-db.index', ['table' => 'categories', 'branch' => $root]))->assertOk();
        $this->assertEqualsCanonicalizing([$root, $child, $grandchild], collect($response->viewData('records')->items())->pluck('id')->all());
        $response->assertSeeInOrder(['<p>絞り込み条件</p>', '<tr><th>blog_id</th>', '<tr><th>id</th><td>' . $root . '（JavaScript）と、その子・孫（parent_id でたどる）</td><td class="filter-clear"><form method="GET" action="' . route('database.blogos-db.index', ['table' => 'categories']) . '"><button type="submit" class="btn-secondary">解除</button></form></td></tr>'], false)
            ->assertDontSee('絞り込みを解除する')
            // 文字で絞り込むときも、branch を持ったまま送る（「条件」パネルの id の選ぶ欄で選んだまま。D-148-04）
            ->assertSee('<option value="' . $root . '" selected>' . $root . '（JavaScript）</option>', false)
            ->assertDontSee('<input type="hidden" name="branch"', false);

        // 条件が2つ（branch と文字）のとき：「解除」は、その条件だけを外す（ほかの条件は hidden で送る。ページは1ページ目に戻す。D-147-01）
        $html = $this->get(route('database.blogos-db.index', ['table' => 'categories', 'branch' => $root, 'q' => 'js', 'page' => 2]))->assertOk()->getContent();
        $this->assertStringContainsString('<td class="filter-clear"><form method="GET" action="' . route('database.blogos-db.index', ['table' => 'categories']) . '"><input type="hidden" name="q" value="js"> <button type="submit" class="btn-secondary">解除</button>', $html);
        $this->assertStringContainsString('<td class="filter-clear"><form method="GET" action="' . route('database.blogos-db.index', ['table' => 'categories']) . '"><input type="hidden" name="branch" value="' . $root . '"> <button type="submit" class="btn-secondary">解除</button>', $html);
        $this->assertStringNotContainsString('name="page" value="2"', $html);

        // カテゴリの一覧は、カテゴリ一覧（/categories）と同じ親子の順。名前の列を深さで字下げし、子には「└」。列は id・name・slug・synced_at だけ（D-147-02・D-147-03）
        $response = $this->get(route('database.blogos-db.index', ['table' => 'categories']))->assertOk();
        $this->assertSame([$root, $child, $grandchild, $other], collect($response->viewData('records')->items())->pluck('id')->all());
        $this->assertSame(['id', 'name', 'slug', 'synced_at'], $response->viewData('columns'));
        $response->assertSee('表示件数：4件（親子の順）')
            ->assertSee('<th>synced_at</th>', false)
            ->assertDontSee('<th>wordpress_id</th>', false)
            ->assertDontSee('<th>parent_id</th>', false);
        $this->assertMatchesRegularExpression('#<td\s+style="padding-left:4px;"\s*>JavaScript</td>#u', $response->getContent());
        $this->assertMatchesRegularExpression('#<td\s+style="padding-left:24px;"\s*><span class="text-muted">└ </span>基礎</td>#u', $response->getContent());
        $this->assertMatchesRegularExpression('#<td\s+style="padding-left:44px;"\s*><span class="text-muted">└ </span>変数</td>#u', $response->getContent());
        // ほかのテーブルは、これまでどおり主キーの降順で、全ての列
        $this->get(route('database.blogos-db.index', ['table' => 'blogs']))->assertOk()->assertSee('（id降順）')->assertDontSee('└ ');

        // 子から始めると、子と孫だけ
        $this->assertEqualsCanonicalizing([$child, $grandchild], collect($this->get(route('database.blogos-db.index', ['table' => 'categories', 'branch' => $child]))->viewData('records')->items())->pluck('id')->all());
        // ない行・親子をたどる列のないテーブルでは、branch を使わない
        $this->assertSame(4, $this->get(route('database.blogos-db.index', ['table' => 'categories', 'branch' => 999999]))->assertDontSee('と、その子・孫')->viewData('records')->total());
        $this->get(route('database.blogos-db.index', ['table' => 'sync_runs', 'branch' => 1]))->assertOk()->assertDontSee('と、その子・孫');
        $this->assertNotNull($other);
    }

    /**
     * 「条件」パネルの、カテゴリを選ぶ欄（D-148-03・D-148-04）と、カテゴリの変更履歴の一覧の列・値の出し方（D-148-02）
     */
    public function test_category_select_filters_and_history_list(): void
    {
        $this->actingAs(User::factory()->create());
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $root = DB::table('categories')->insertGetId(['blog_id' => $blog->id, 'wordpress_id' => 10, 'name' => 'JavaScript', 'slug' => 'js']);
        $child = DB::table('categories')->insertGetId(['blog_id' => $blog->id, 'wordpress_id' => 11, 'name' => '基礎', 'slug' => 'js-basic', 'parent_id' => $root]);
        $other = DB::table('categories')->insertGetId(['blog_id' => $blog->id, 'wordpress_id' => 1, 'name' => '未分類', 'slug' => 'uncategorized']);
        $history = fn (int $category, string $source) => DB::table('category_histories')->insertGetId([
            'blog_id' => $blog->id, 'category_id' => $category, 'change_set_id' => (string) \Illuminate\Support\Str::uuid(),
            'field' => '__created', 'source' => $source, 'changed_at' => now(),
        ]);
        $history($root, 'wp_sync');
        $history($child, 'blogos_push');

        // カテゴリ（BlogOS の DB）：項目名は「id」、選択肢は子を持つカテゴリだけ（カテゴリ一覧の「親カテゴリ」と同じ）。初めは指定なし
        $response = $this->get(route('database.blogos-db.index', ['table' => 'categories']))->assertOk();
        $response->assertSeeInOrder(['<label>id', '<select name="branch">', '<option value="">（指定なし）</option>', '<option value="' . $root . '" >' . $root . '（JavaScript）</option>', '</select>'], false)
            ->assertDontSee('（基礎）</option>', false)
            ->assertDontSee('（未分類）</option>', false);
        // 指定なしで送ると、絞り込まない
        $this->assertSame(3, $this->get(route('database.blogos-db.index', ['table' => 'categories', 'branch' => '']))->viewData('records')->total());

        // カテゴリの変更履歴：列は id・category_id・source・field・changed_at。category_id はカテゴリの名前（詳細へのリンク）、source は日本語の名前
        $response = $this->get(route('database.blogos-db.index', ['table' => 'category_histories']))->assertOk();
        $this->assertSame(['id', 'category_id', 'source', 'field', 'changed_at'], $response->viewData('columns'));
        $response->assertSee('<a href="' . route('database.blogos-db.show', ['table' => 'categories', 'id' => $child]) . '">基礎</a>', false)
            ->assertSee('同期で取り込んだ WordPress 側の変更')
            ->assertSee('BlogOS から反映した結果')
            ->assertDontSee('<td >wp_sync</td>', false)
            ->assertDontSee('<th>change_set_id</th>', false);
        // category_id の選ぶ欄：全てのカテゴリを親子の順に（子は字下げと「└」）、「ID（名前）」で出す
        $response->assertSeeInOrder(['<input type="hidden" name="column" value="category_id">', '<label>category_id', '<select name="value">', '<option value="">（指定なし）</option>',
            '<option value="' . $root . '" >' . $root . '（JavaScript）</option>', '<option value="' . $child . '" >　└ ' . $child . '（基礎）</option>', '<option value="' . $other . '" >' . $other . '（未分類）</option>'], false);

        // 選んで絞り込む：そのカテゴリの履歴だけ。「絞り込み条件」は「ID（名前）」
        $response = $this->get(route('database.blogos-db.index', ['table' => 'category_histories', 'column' => 'category_id', 'value' => $child]))->assertOk();
        $this->assertSame(1, $response->viewData('records')->total());
        $response->assertSee('<option value="' . $child . '" selected>', false)
            ->assertSee('<tr><th>category_id</th><td>' . $child . '（基礎）</td>', false);
        // 指定なし（値が空）なら、絞り込まない
        $this->assertSame(2, $this->get(route('database.blogos-db.index', ['table' => 'category_histories', 'column' => 'category_id', 'value' => '']))->viewData('records')->total());
    }
}
