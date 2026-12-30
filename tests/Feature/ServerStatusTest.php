<?php

namespace Tests\Feature;

use App\Models\ScheduledTaskRun;
use App\Models\User;
use App\Services\ServerStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * XServer情報（D-71）：読み取るだけで、DB を変えない
 */
class ServerStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_shows_status_without_changing_db(): void
    {
        ScheduledTaskRun::create(['task_key' => 'model:prune', 'trigger' => 'scheduled', 'status' => 'succeeded', 'started_at' => now()->subYears(2)]);
        ScheduledTaskRun::create(['task_key' => 'model:prune', 'trigger' => 'scheduled', 'status' => 'succeeded', 'started_at' => now()->subDay()]);
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->timestamp, 'created_at' => now()->timestamp]);

        $this->actingAs(User::factory()->create())
            ->get(route('server.index'))
            ->assertOk()
            ->assertSee('<h1>XServer情報 <span class="tip"', false)
            ->assertSee('最後の読み取り：')
            ->assertSee('<h2>基本情報</h2>', false)->assertDontSee('サーバーの基本情報')
            ->assertDontSee('サーバーの負荷')
            ->assertSee('default 1件')
            // 古い記録の削除のパネルは、定期実行「古い記録の削除」の詳細に移した（D-188-04）
            ->assertDontSee('今削除の対象');
        $this->get(route('scheduled-tasks.show', ['key' => 'model:prune']))->assertOk()
            ->assertSee('scheduled_task_runs')->assertSee('今削除の対象');

        // 削除の対象は数えるだけで、消さない
        $this->assertSame(2, ScheduledTaskRun::count());
    }

    public function test_blog_breakdown_splits_rows_and_estimated_size(): void
    {
        $user = User::factory()->create();
        $a = \App\Models\Blog::create(['home' => 'https://a.example.test', 'display_name' => 'ブログA', 'is_selected' => true]);
        $b = \App\Models\Blog::create(['home' => 'https://b.example.test', 'display_name' => 'ブログB', 'is_selected' => false, 'archived_at' => now()]);
        // 本文の長い記事のブログほど、容量の見積もりが大きくなる
        \App\Models\Post::create(['blog_id' => $a->id, 'wordpress_id' => 1, 'title_raw' => 'A', 'status' => 'publish', 'link' => 'https://a.example.test/1', 'content_raw' => str_repeat('あ', 3000)]);
        \App\Models\Post::create(['blog_id' => $b->id, 'wordpress_id' => 1, 'title_raw' => 'B', 'status' => 'publish', 'link' => 'https://b.example.test/1', 'content_raw' => 'い']);
        // blog_id のないテーブルは、親のテーブル（同期の記録）のブログ
        $run = DB::table('sync_runs')->insertGetId(['blog_id' => $b->id, 'trigger' => 'manual', 'status' => 'succeeded', 'started_at' => now()]);
        DB::table('sync_run_resources')->insert(['sync_run_id' => $run, 'resource_type' => 'posts', 'status' => 'succeeded']);

        $status = app(ServerStatusService::class);
        $database = $status->database();
        $breakdown = $status->blogBreakdown($database);

        $this->assertSame(['ブログA', 'ブログB（アーカイブ）', '共通（ブログに属さない）'], array_column($breakdown['buckets'], 'label'));
        $posts = $breakdown['tables']['posts'];
        $this->assertSame(1, $posts[(string) $a->id]['rows']);
        $this->assertSame(1, $posts[(string) $b->id]['rows']);
        $this->assertGreaterThan($posts[(string) $b->id]['bytes'] * 10, $posts[(string) $a->id]['bytes']);
        $this->assertSame(1, $breakdown['tables']['sync_run_resources'][(string) $b->id]['rows']);
        // 利用者はどのブログにも属さない。ブログの行は、そのブログ
        $this->assertSame(1, $breakdown['tables']['users']['common']['rows']);
        $this->assertSame(1, $breakdown['tables']['blogs'][(string) $a->id]['rows']);
        // 内訳の容量の合計は、全体の容量と（丸めの差を除いて）同じ
        $this->assertEqualsWithDelta($database['total_bytes'], array_sum(array_column($breakdown['totals'], 'bytes')), count($database['tables']) * 2);

        // 画面を開いたときには計算しない（まだ計算していなければ、そう出す。D-71-09）
        $this->actingAs($user)->get(route('server.index'))->assertOk()
            ->assertSee('まだ計算していません')->assertDontSee('うち ブログA');

        // 計算して保存すると、画面は最新の結果を読んで出す
        $measurement = $status->measureUsage();
        $this->assertSame(count($database['tables']), $measurement->table_count);
        $saved = $status->latestBreakdown();
        $this->assertSame(1, $saved['tables']['posts'][(string) $a->id]['rows']);
        $this->assertSame(1, $saved['tables']['users']['common']['rows']);
        $this->assertNull(\App\Models\DatabaseUsageItem::where('table_name', 'users')->value('blog_id'));

        // テーブルの一覧は50件ずつのため、全ページをつないで見る（D-98-01）
        $this->serverPageWithAllTables()
            ->assertSee(\App\Support\DisplayTime::format($measurement->measured_at, 'Y-m-d H:i') . ' 時点')
            ->assertSee('うち ブログA')->assertSee('うち 共通（ブログに属さない）')
            // テーブルの表の列は、テーブル・件数・容量の3つ（ブログごとの件数／容量の列はなくした。D-178-01）
            ->assertDontSee('<span class="text-muted">件数／容量</span>', false)
            // 新しいテーブルも、日本語名とテーブル名（括弧なしの薄い色。D-217-03）で全テーブルの一覧へつなぐ
            ->assertSee('DBの使用量の計算</a> <span class="text-muted">database_usage_measurements</span>', false);
        $this->get(route('database.blogos-db.show', ['table' => 'database_usage_measurements', 'id' => $measurement->id]))->assertOk()
            ->assertSee('data-tip="計算にかかった時間（ミリ秒）。"', false)
            ->assertSeeInOrder(['<h2>関連', 'DBの使用量の内訳（database_usage_items）'], false);
    }

    /**
     * DB の使用量の計算は、その日の定期実行が全て終わった後に、定期実行として1回だけ動く（D-71-09）
     */
    public function test_measure_usage_starts_after_all_scheduled_tasks(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $service = app(\App\Services\Schedule\ScheduledTaskService::class);
        $finish = fn (string $key, string $trigger = 'scheduled') => ScheduledTaskRun::create(['task_key' => $key, 'trigger' => $trigger, 'status' => 'succeeded', 'started_at' => now(), 'finished_at' => now(), 'pending_jobs' => 0]);
        $others = array_values(array_filter(array_keys(\App\Support\ScheduledTasks::TASKS), fn ($key) => $key !== 'database:measure-usage'));

        // 時刻では登録しない
        $schedule = app(\Illuminate\Console\Scheduling\Schedule::class);
        $service->register($schedule);
        $this->assertNotContains('database:measure-usage', array_map(fn ($event) => $event->description, $schedule->events()));

        // まだ終わっていない定期実行がある（今すぐ実行は数えない）
        foreach ($others as $key) {
            if ($key !== 'blogs:sync') {
                $finish($key);
            }
        }
        $finish('blogs:sync', 'manual');
        $service->startAfterAll();
        \Illuminate\Support\Facades\Queue::assertNothingPushed();

        // 動いている定期実行がある
        $running = ScheduledTaskRun::create(['task_key' => 'blogs:sync', 'trigger' => 'scheduled', 'status' => 'running', 'started_at' => now(), 'pending_jobs' => 1]);
        $service->startAfterAll();
        \Illuminate\Support\Facades\Queue::assertNothingPushed();

        // 全て終わったら、1回だけ登録する
        $running->update(['status' => 'succeeded', 'finished_at' => now(), 'pending_jobs' => 0]);
        $service->startAfterAll();
        $service->startAfterAll();
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\RunScheduledTaskJob::class, 1);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\RunScheduledTaskJob::class, fn ($job) => $job->taskKey === 'database:measure-usage' && $job->trigger === 'scheduled');
    }

    public function test_wordpress_tables_are_shown_like_wordpress_data_page(): void
    {
        $blog = \App\Models\Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        \App\Models\Tag::create(['blog_id' => $blog->id, 'wordpress_id' => 1, 'name' => 'A', 'slug' => 'a']);
        \App\Models\Tag::create(['blog_id' => $blog->id, 'wordpress_id' => 2, 'name' => 'B', 'slug' => 'b', 'wordpress_deleted_at' => now()]);

        // 取り込んだ WordPress のデータのテーブルは「名前（テーブル名）」のリンクで出す（D-71-07）。
        // リンクは、ほかのテーブルと同じ BlogOS の DB のテーブルの一覧（D-131-01）
        // テーブルの一覧は50件ずつのため、全ページをつないで見る（D-98-01）
        $this->actingAs(User::factory()->create());
        $database = DB::connection()->getDatabaseName();
        $this->get(route('server.index'))->assertOk()
            // 2列の表の先頭に、データベース（名前と版）。「/ ○テーブル」は出さない。テーブルの表は閉じた欄の外で、
            // 列はテーブル・件数・容量の3つ（WordPress側で削除済みの列はなくした）。最初は容量の大きい順（↓）（D-178-01）
            ->assertSeeInOrder(['<h2>DB（BlogOS）</h2>', '<tr><th>データベース</th><td>' . $database . '（', '使用率', '<p class="list-count">全',
                '>テーブル</a></th>', '>件数</a></th>', '>容量（データと索引）<span class="list-sort-icon" aria-label="降順">↓</span></a></th>', '件</span> を表示'], false)
            ->assertDontSee('テーブルごとの件数と容量')->assertDontSee('うちWordPress側で削除済み')->assertDontSee('テーブル</p>', false);
        $this->serverPageWithAllTables()
            ->assertSee('<a href="' . route('database.blogos-db.index', ['table' => 'tags']) . '">タグ</a> <span class="text-muted">tags</span></td>', false)
            // ほかのテーブルも「日本語名 テーブル名」（テーブル名は括弧なしの薄い色。D-217-03）で、全テーブルの一覧へつなぐ（D-80）
            ->assertSee('<a href="' . route('database.blogos-db.index', ['table' => 'scheduled_task_runs']) . '">定期実行の記録</a> <span class="text-muted">scheduled_task_runs</span>', false);
    }

    public function test_prunable_counts_records_past_retention(): void
    {
        ScheduledTaskRun::create(['task_key' => 'model:prune', 'trigger' => 'scheduled', 'status' => 'succeeded', 'started_at' => now()->subYears(2)]);
        ScheduledTaskRun::create(['task_key' => 'model:prune', 'trigger' => 'scheduled', 'status' => 'succeeded', 'started_at' => now()->subDay()]);

        $item = collect(app(ServerStatusService::class)->prunable())->firstWhere('table', 'scheduled_task_runs');

        $this->assertSame(2, $item['rows']);
        $this->assertSame(1, $item['prunable']);
        $this->assertNotNull($item['oldest']);
    }

    public function test_database_lists_tables_with_size(): void
    {
        $database = app(ServerStatusService::class)->database();

        $this->assertContains('scheduled_task_runs', array_column($database['tables'], 'name'));
        $this->assertGreaterThan(0, $database['total_bytes']);
        $this->assertSame(5000 * 1024 * 1024, $database['capacity_bytes']);
        $this->assertEqualsWithDelta($database['total_bytes'] / (5000 * 1024 * 1024), $database['usage_ratio'], 0.000001);
    }

    public function test_other_database_is_read_and_matched_to_blog(): void
    {
        $schema = 'blogos_testing_wp';
        try {
            DB::statement("create database if not exists `{$schema}`");
        } catch (\Throwable) {
            $this->markTestSkipped('テスト用の DB を作れない');
        }

        try {
            DB::statement("create table `{$schema}`.`wp_options` (option_id int primary key auto_increment, option_name varchar(191), option_value text)");
            DB::table("{$schema}.wp_options")->insert([
                ['option_name' => 'home', 'option_value' => 'https://blog.example.test'],
                ['option_name' => 'blogname', 'option_value' => 'テスト'],
            ]);
            $blog = \App\Models\Blog::create(['display_name' => 'テストのブログ', 'home' => 'http://blog.example.test/', 'is_selected' => true]);

            $other = collect(app(ServerStatusService::class)->otherDatabases())->first(fn ($item) => $item['database']['name'] === $schema);

            $this->assertNotNull($other);
            $this->assertSame('https://blog.example.test', $other['home']);
            $this->assertTrue($blog->is($other['blog']));
            $this->assertSame([['name' => 'wp_options', 'rows' => 2]], array_map(fn ($table) => ['name' => $table['name'], 'rows' => $table['rows']], $other['database']['tables']));

            // 読むだけで、WordPress の DB を変えない
            $this->actingAs(User::factory()->create())->get(route('server.index'))->assertOk()->assertSee('WordPress：' . $blog->display_name)
                // 2列の表の先頭に、サイトの URL（リンク）→ データベース（名前と版）。以前の表の上の文は出さない（D-178-01）
                ->assertSeeInOrder(['WordPress：' . $blog->display_name, '<tr><th>サイトの URL</th><td><a href="https://blog.example.test"', '<tr><th>データベース</th><td>' . $schema . '（', '使用率', '<p class="list-count">全 1<span class="num-unit">件</span></p>'], false)
                ->assertDontSee('サイトの URL：')
                // WordPress の DB のテーブルは、WordPress の DB の一覧へつなぐ（BlogOS の DB の一覧へのリンクにしない。D-81）
                ->assertSee('<a href="' . route('database.wordpress-db.index', ['schema' => $schema, 'table' => 'wp_options']) . '">サイトの設定</a> <span class="text-muted">wp_options</span>', false)
                ->assertDontSee(route('database.blogos-db.index', ['table' => 'wp_options']), false);
            $this->assertSame(2, DB::table("{$schema}.wp_options")->count());
        } finally {
            DB::statement("drop database if exists `{$schema}`");
        }
    }

    public function test_usage_ratio_is_not_shown_without_capacity(): void
    {
        config(['blogos.server.db_capacity_mb' => null]);

        $database = app(ServerStatusService::class)->database();

        $this->assertNull($database['capacity_bytes']);
        $this->assertNull($database['usage_ratio']);
    }
}
