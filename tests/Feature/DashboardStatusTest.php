<?php

namespace Tests\Feature;

use App\Enums\DraftState;
use App\Enums\GoogleIndexCategory;
use App\Models\ArticleDraft;
use App\Models\Blog;
use App\Models\Category;
use App\Models\GoogleIndexStatus;
use App\Models\Post;
use App\Models\ScheduledTaskRun;
use App\Models\User;
use App\Models\WordPressComponent;
use App\Services\Articles\InternalLinkChecker;
use App\Services\Dashboard\DashboardDetailService;
use App\Services\Dashboard\DashboardOverviewService;
use App\Services\Dashboard\DashboardStatusService;
use App\Services\ThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * トップページの状態のパネルと、アークリアクターの色（D-49-07）。数字のパネルの判定（D-206）。ワイドモニターの幅の詳細のパネル（D-208）
 */
class DashboardStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function data(array $overrides = []): array
    {
        return $overrides + [
            'selectedBlog'      => new Blog(['display_name' => 'Example']),
            'syncStatus'        => ['state' => 'idle', 'unresolved_issue_count' => 0, 'latest_run' => ['status' => 'succeeded', 'status_label' => '成功', 'started_at' => now(), 'finished_at' => now()]],
            'scheduleNotice'    => ['failed' => [], 'stopped' => false],
            'wordpressNotice'   => ['updates' => 0, 'closed' => 0],
            'priceNotice'       => ['pending' => 0, 'failed' => false, 'applied' => 0],
            'brokenLinks'       => 0,
            'linkSwitchDrafts'  => 0,
            'affiliateSuspects' => 0,
        ];
    }

    protected function panels(array $data, string $creditLevel = 'ok'): array
    {
        $credit = ['balance' => 10.0, 'level' => $creditLevel];

        return app(DashboardStatusService::class)->panels($data, $credit, true);
    }

    public function test_overall_state_is_the_worst_panel(): void
    {
        $service = app(DashboardStatusService::class);

        $normal = $this->panels($this->data());
        $this->assertSame('normal', $service->overall($normal));
        $this->assertSame(['error' => 0, 'warn' => 0], $service->counts($normal));
        // パネルのリンクの文言
        $this->assertSame(['WordPressとの同期履歴', '定期実行履歴', 'WordPress情報'], [
            collect($normal)->firstWhere('key', 'sync')['link'],
            collect($normal)->firstWhere('key', 'schedule')['link'],
            collect($normal)->firstWhere('key', 'wordpress')['link'],
        ]);

        // WordPress の更新は注意、AI の残高が少ないのも注意 → 金
        $warning = $this->panels($this->data(['wordpressNotice' => ['updates' => 2, 'closed' => 0]]), 'warning');
        $this->assertSame('warning', $service->overall($warning));
        $this->assertSame(['error' => 0, 'warn' => 2], $service->counts($warning));

        // OpenAI API料金表の行（トップページのお知らせと同じ書き出し。D-63-29）
        $pricePanels = $this->panels($this->data(['priceNotice' => ['pending' => 2, 'failed' => true, 'applied' => 0]]));
        $this->assertSame(['OpenAI API料金表：読み取れなかった料金あり', 'OpenAI API料金表：値下がりの確認待ち 2件'], collect($pricePanels)->firstWhere('key', 'credit')['lines']);

        // リンク切れは要対応 → 赤
        $critical = $this->panels($this->data(['brokenLinks' => 3]));
        $this->assertSame('critical', $service->overall($critical));
        $links = collect($critical)->firstWhere('key', 'links');
        $this->assertSame(['error', 'リンク切れ 3件'], [$links['state'], $links['value']]);

        // 同期の実行中は、AI の実行中の動き（D-76）
        $this->assertTrue($service->busy($this->data(['syncStatus' => ['state' => 'running', 'unresolved_issue_count' => 0, 'latest_run' => null]])));
    }

    public function test_busy_while_queue_jobs_or_scheduled_tasks_run(): void
    {
        $service = app(DashboardStatusService::class);
        config(['queue.default' => 'database']);
        $this->assertFalse($service->busy($this->data()));

        // 再試行の待ち（開始の時刻が先）は数えない
        $job = ['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => now()->addMinutes(5)->getTimestamp(), 'created_at' => now()->getTimestamp()];
        DB::table('jobs')->insert($job);
        $this->assertFalse($service->busy($this->data()));

        // 開始待ちの処理（AI の実行・画像の作成など）がある
        DB::table('jobs')->insert(['available_at' => now()->getTimestamp()] + $job);
        $this->assertTrue($service->busy($this->data()));
        DB::table('jobs')->delete();

        // 定期実行の実行中（途中で止まったとみなすものは数えない）
        ScheduledTaskRun::create(['task_key' => 'model:prune', 'trigger' => 'scheduled', 'status' => 'running', 'started_at' => now()->subHours(ScheduledTaskRun::STALE_HOURS + 1)]);
        $this->assertFalse($service->busy($this->data()));
        ScheduledTaskRun::create(['task_key' => 'model:prune', 'trigger' => 'scheduled', 'status' => 'running', 'started_at' => now()]);
        $this->assertTrue($service->busy($this->data()));
    }

    public function test_reactor_status_and_compare_page(): void
    {
        $this->actingAs(User::factory()->create());
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        WordPressComponent::create(['blog_id' => $blog->id, 'type' => 'plugin', 'slug' => 'old-plugin', 'name' => 'Old Plugin', 'wporg_state' => 'closed']);
        ScheduledTaskRun::create(['task_key' => 'model:prune', 'trigger' => 'scheduled', 'status' => 'running', 'started_at' => now()]);

        // 開いている間に読む状態（D-76）
        $this->getJson(route('api.reactor.status'))->assertOk()
            ->assertJson(['state' => 'critical', 'busy' => true, 'counts' => ['error' => 1]]);

        // トップページのアークリアクターに、状態を読む先を付ける
        app(ThemeService::class)->select('ironman', null);
        $this->get(route('home'))->assertOk()
            ->assertSee('data-busy="1"', false)
            ->assertSee('data-status-url="' . route('api.reactor.status') . '"', false);
        // 画面「アニメーション」から、動きを見比べる画面へ（D-198）
        $this->get(route('animations.index'))->assertOk()->assertSee(route('reactor.compare'));

        // 動きを見比べる画面：6つの状態を、見比べ用（data-preview）で並べる
        $response = $this->get(route('reactor.compare'))->assertOk()
            ->assertSeeInOrder(['トップページの通常時', 'パネル（引き出し）の通常時', 'AI の実行中', '音声：聞いている間', '音声：考えている間', '音声：話している間'])
            ->assertSee('data-scene="drawer"', false)
            ->assertSee('data-voice="thinking"', false)
            // 速さは部分ごとの表（赤のときの値も持つ）、条件は押すと開く行。色の補足は、色のパネルの名前のツールチップ
            ->assertSeeInOrder(['<details class="reactor-compare-details">', '<summary><strong>トップページの通常時</strong></summary>', '>HUDの円</th>', '>外側の輪</th>', '>脈打ち</th>', '<span class="reactor-compare-speed-critical">1.5秒</span>', '>コイルの電気</th>'], false)
            ->assertSeeInOrder(['class="expand-row"', 'この動きになるとき', 'class="expand-row-detail"', '通常時に戻るとき'], false)
            ->assertDontSee('<p class="text-muted">色は、', false);
        $this->assertSame(6, substr_count($response->getContent(), 'data-preview="1"'));
    }

    public function test_ironman_dashboard_shows_panels_and_reactor_state(): void
    {
        $this->actingAs(User::factory()->create());
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        WordPressComponent::create(['blog_id' => $blog->id, 'type' => 'plugin', 'slug' => 'old-plugin', 'name' => 'Old Plugin', 'wporg_state' => 'closed']);
        app(ThemeService::class)->select('ironman', null);

        $this->get(route('home'))->assertOk()
            // SYSTEM STATUS の帯と、AI の稼働状況の見出しの帯は出さない（全体の状態はアークリアクターの色。D-206-01）
            ->assertDontSee('SYSTEM STATUS')
            ->assertDontSee('hud-crew-bar', false)
            ->assertSee('data-state="critical"', false)
            // 定期実行のパネル：裏の処理の種類ごとの行を3つ。公開停止のプラグインは要対応で、失敗と同じく上に出す（D-211-01）
            ->assertSeeInOrder(['定期実行', '全13件：正常 12', '要対応 1', 'WordPress の更新の確認', '公開停止のプラグイン 1件', '要対応', '定期実行履歴'])
            ->assertSee('js/dashboard/schedule.js', false)
            // 左の列：記事ステータス・SEOスコア・教材・提携、右の列：アクセス解析・収益サマリー・AI の残高・DB の使用率（D-206-01）
            ->assertSeeInOrder(['記事ステータス', '内部リンク切れ', '投稿一覧', 'SEOスコア', 'PageSpeed Insights情報', '教材・提携'])
            ->assertSeeInOrder(['アクセス解析（直近30日）', '収益サマリー', 'Google AdSense', 'A8.net', 'AI の残高', 'DB の使用率'])
            ->assertSee('images/revenue/adsense.svg', false)
            ->assertDontSee('内部リンクを確認する')
            // DB の使用率：名前と容量の2行（ブログの「WordPress」は、マウスを乗せたときの説明だけ。D-212-01）
            ->assertSee('title="ブログ（WordPress） の DB', false)
            ->assertDontSee('<small>WordPress</small>', false)
            // 入口（ARTICLES など）は、ヘッダーのメニューバーに出す（D-167-01）
            ->assertSee('<span class="site-menu-code">ARTICLES</span>', false)
            ->assertDontSee('hud-link-panel', false)
            // 「今すぐ同期」のボタンは置かない（メニューの「設定 → 定期実行」の「即時実行」から。D-168-02）
            ->assertDontSee('今すぐ同期')
            // アークリアクターから全てのパネルへ線を引く範囲（D-73-03）
            ->assertSee('<div class="hud-board">', false)
            ->assertSee('<svg class="hud-connectors"', false)
            // ワイドモニターの幅でだけ出す詳細のパネル（出す幅は CSS。もとのパネルと線でつなぐ。D-208-01・D-208-05）
            ->assertSeeInOrder(['hud-wide-left', 'カテゴリ別', 'カテゴリ一覧', '検索での結果', 'インデックス率', '1ページ目の割合', 'hud-wide-right', '流入元と人気の記事', '収益の推移'], false)
            ->assertSee('data-detail-of="articles"', false)
            ->assertSee('data-detail-of="seo"', false)
            ->assertSee('data-detail-of="access"', false)
            ->assertSee('data-detail-of="revenue"', false)
            ->assertSee('<svg class="hud-connectors hud-detail-connectors"', false)
            ->assertSee('js/dashboard/details.js', false);

        // 詳細のパネルは 2000px 以上でだけ出す（PC・iPad・スマホでは出さない。D-208-01）
        $wide = file_get_contents(public_path('themes/ironman/css/components/dashboard-wide.css'));
        $this->assertMatchesRegularExpression('/^\.hud-wide-side,\s*\.hud-detail-connectors \{\s*display: none;/m', $wide);
        $this->assertSame(1, preg_match_all('/@media[^{]*\{/', $wide));
        $this->assertStringContainsString('@media (min-width: 2000px)', $wide);

        // パネルの中のリンクは、各画面の上のリンクと同じ青（base.css の a）。白にする指定を置かない（D-168-01）
        $this->assertDoesNotMatchRegularExpression('/\.hud-panel a\s*\{/', file_get_contents(public_path('themes/ironman/css/components/panel.css')));
    }

    public function test_blank_dashboard_lists_links_by_group(): void
    {
        $this->actingAs(User::factory()->create());
        Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);

        $this->get(route('home'))->assertOk()
            // 入口は「記事：リンク / リンク」の行ではなく、ヘッダーのメニューバーに出す（D-167-01）
            ->assertDontSee('記事：', false)
            ->assertSee('<span class="site-menu-label">記事</span>', false)
            ->assertSee(route('articles.index', ['type' => 'posts']))
            ->assertSee('id="sync-state"', false)
            ->assertDontSee('今すぐ同期')
            ->assertDontSee('SYSTEM STATUS')
            // ログアウトは、ヘッダーのアイコンだけ（D-54）
            ->assertSee('class="logout-button"', false)
            ->assertDontSee('>ログアウト</button>', false);
    }

    public function test_overview_states_and_changes(): void
    {
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $service = app(DashboardOverviewService::class);

        // 点数の区切り：90 以上 ok・50 以上 warn・それ未満 error・値なし none（D-206-03）
        $this->assertSame(['ok', 'warn', 'warn', 'error', 'none'], array_map(fn ($score) => $service->scoreState($score), [90.0, 89.9, 50.0, 49.9, null]));

        // データがなければ、判定しない
        $this->assertSame('none', $service->access($blog)['state']);
        $this->assertSame('none', $service->revenue($blog)['state']);

        // アクセス解析：直近30日（最後の日まで）と、その前の30日。20% 以上減ったら注意
        $last = now()->startOfDay();
        foreach (range(0, 59) as $i) {
            DB::table('google_analytics_site_daily')->insert(['blog_id' => $blog->id, 'date' => $last->copy()->subDays($i)->toDateString(), 'screen_page_views' => $i < 30 ? 7 : 10, 'active_users' => 1]);
        }
        $access = $service->access($blog);
        $this->assertSame(210, $access['pv']);
        $this->assertSame(-30.0, $access['change']);
        $this->assertSame('warn', $access['state']);
        $this->assertCount(30, $access['days']);

        // 収益サマリー：月初から最後の日まで、先月の同じ日までと比べる
        $day = now()->startOfMonth()->addDays(1);
        DB::table('google_adsense_site_daily')->insert([
            ['blog_id' => $blog->id, 'date' => $day->toDateString(), 'estimated_earnings' => 120],
            ['blog_id' => $blog->id, 'date' => $day->copy()->subMonthNoOverflow()->toDateString(), 'estimated_earnings' => 100],
        ]);
        $revenue = $service->revenue($blog);
        $this->assertSame(120.0, $revenue['adsense']);
        $this->assertSame(20.0, $revenue['change']);
        $this->assertSame('ok', $revenue['state']);

        // DB の使用率：BlogOS の DB は、データと索引の合計 ÷ 上限（設定）。WordPress の DB が見つからなければ値なし
        config(['blogos.server.db_capacity_mb' => 5000]);
        $database = $service->database($blog);
        $this->assertSame(['blogos', 'wordpress'], array_column($database['items'], 'key'));
        $this->assertNotNull($database['items'][0]['percent']);
        $this->assertNull($database['items'][1]['percent']);
        $this->assertSame('ok', $database['state']);
    }

    public function test_detail_panels_for_wide_monitor(): void
    {
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $service = app(DashboardDetailService::class);
        $post = fn (int $id, string $status) => Post::create(['blog_id' => $blog->id, 'wordpress_id' => $id, 'title_raw' => "記事{$id}", 'title_rendered' => "記事{$id} &amp; A", 'status' => $status, 'content_raw' => '', 'link' => "https://blog.example.test/{$id}/"]);

        // データがなければ、値なし
        $this->assertSame('none', $service->search($blog)['state']);
        $this->assertSame([], $service->access($blog)['channels']);
        $this->assertNull($service->revenue($blog)['to']);

        // カテゴリ別：上のカテゴリは、下のカテゴリの記事も1回ずつ数える。2つのカテゴリにある記事は両方で数える
        $aws = Category::create(['blog_id' => $blog->id, 'wordpress_id' => 1, 'name' => 'AWS']);
        $s3 = Category::create(['blog_id' => $blog->id, 'wordpress_id' => 2, 'name' => 'S3', 'parent_id' => $aws->id]);
        $js = Category::create(['blog_id' => $blog->id, 'wordpress_id' => 3, 'name' => 'JavaScript']);
        $a = $post(10, 'publish');
        $b = $post(11, 'draft');
        $c = $post(12, 'publish');
        DB::table('post_categories')->insert([
            ['post_id' => $a->id, 'category_id' => $aws->id], ['post_id' => $a->id, 'category_id' => $s3->id],
            ['post_id' => $b->id, 'category_id' => $s3->id], ['post_id' => $c->id, 'category_id' => $js->id], ['post_id' => $c->id, 'category_id' => $s3->id],
        ]);
        ArticleDraft::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'blog_id' => $blog->id, 'post_id' => $c->id, 'target_type' => 'post', 'title_raw' => 'x', 'content_raw' => '', 'state' => DraftState::Editing->value]);
        $categories = $service->categories($blog, app(InternalLinkChecker::class));
        $this->assertSame(['AWS', 'JavaScript'], array_column($categories['rows'], 'name'));
        $this->assertSame(['published' => 2, 'drafts' => 1, 'future' => 0, 'rewrite' => 1, 'broken' => 0], $categories['rows'][0]['counts']);
        $this->assertSame([['id' => $s3->id, 'name' => 'S3', 'depth' => 1, 'counts' => ['published' => 2, 'drafts' => 1, 'future' => 0, 'rewrite' => 1, 'broken' => 0]]], $categories['rows'][0]['children']);
        $this->assertSame(1, $categories['rows'][1]['counts']['published']);

        // 検索での結果：インデックス率（公開中の記事のうち、確認した記事で登録済みの割合）と、1ページ目の割合（平均掲載順位は表示回数で重みづけ）
        GoogleIndexStatus::create(['blog_id' => $blog->id, 'post_id' => $a->id, 'url' => $a->link, 'category' => GoogleIndexCategory::Indexed]);
        GoogleIndexStatus::create(['blog_id' => $blog->id, 'post_id' => $c->id, 'url' => $c->link, 'category' => GoogleIndexCategory::Discovered]);
        GoogleIndexStatus::create(['blog_id' => $blog->id, 'post_id' => $b->id, 'url' => $b->link, 'category' => GoogleIndexCategory::Indexed]);
        $day = now()->startOfDay();
        foreach ([[$a, 0, 10, 90, 4.0], [$a, 1, 0, 10, 40.0], [$c, 0, 1, 100, 20.0]] as [$p, $back, $clicks, $impressions, $position]) {
            $date = $day->copy()->subDays($back)->toDateString();
            DB::table('google_search_console_page_daily')->insert(['blog_id' => $blog->id, 'date' => $date, 'page_url' => $p->link, 'page_url_hash' => sha1($p->link . $date), 'post_id' => $p->id, 'clicks' => $clicks, 'impressions' => $impressions, 'ctr' => $clicks / $impressions, 'position' => $position]);
        }
        $search = $service->search($blog);
        $this->assertSame(['rate' => 50.0, 'indexed' => 1, 'inspected' => 2, 'state' => 'warn'], $search['index']);
        // a は (4×90 + 40×10) ÷ 100 = 7.6 位、c は 20 位。全体の平均は (360 + 400 + 2000) ÷ 200 = 13.8 位、クリック率は 11 ÷ 200
        $this->assertSame(50.0, $search['top']['rate']);
        $this->assertSame(13.8, $search['top']['position']);
        $this->assertSame(5.5, $search['top']['ctr']);
        $this->assertSame('warn', $search['state']);
        $this->assertSame(['ok', 'warn', 'error', 'none'], [$service->gradeState(80.0, [80.0, 50.0]), $service->gradeState(50.0, [80.0, 50.0]), $service->gradeState(49.9, [80.0, 50.0]), $service->gradeState(null, [80.0, 50.0])]);

        // 流入元と人気の記事：上位3つとその他。記事の題名は HTML の文字を戻す
        DB::table('google_analytics_site_daily')->insert(['blog_id' => $blog->id, 'date' => $day->toDateString(), 'screen_page_views' => 100]);
        foreach (['Organic Search' => 60, 'Direct' => 20, 'Referral' => 10, 'Email' => 6, 'Unassigned' => 4] as $channel => $pv) {
            DB::table('google_analytics_page_channel_daily')->insert(['blog_id' => $blog->id, 'date' => $day->toDateString(), 'page_path' => '/' . $channel, 'page_path_hash' => sha1($channel), 'channel_group' => $channel, 'screen_page_views' => $pv]);
        }
        foreach ([[$a, 30], [$c, 50]] as [$p, $pv]) {
            DB::table('google_analytics_page_daily')->insert(['blog_id' => $blog->id, 'date' => $day->toDateString(), 'page_path' => '/' . $p->id, 'page_path_hash' => sha1((string) $p->id), 'post_id' => $p->id, 'screen_page_views' => $pv]);
        }
        $access = $service->access($blog);
        $this->assertSame([['自然検索', 60.0], ['直接', 20.0], ['ほかのサイトから', 10.0], ['その他', 10.0]], array_map(fn ($row) => [$row['name'], $row['percent']], $access['channels']));
        $this->assertSame([[$c->id, '記事12 & A', 50], [$a->id, '記事10 & A', 30]], array_map(fn ($row) => array_values($row), $access['pages']));

        // 収益の推移：6か月の月ごとの収益と、今月の指標（月末の見込み・ページ RPM・クリック率・クリック単価）
        $last = now()->startOfMonth()->addDays(9);
        DB::table('google_adsense_site_daily')->insert([
            ['blog_id' => $blog->id, 'date' => $last->toDateString(), 'estimated_earnings' => 50, 'page_views' => 1000, 'clicks' => 5, 'impressions' => 2000],
            ['blog_id' => $blog->id, 'date' => $last->copy()->subMonthsNoOverflow(2)->toDateString(), 'estimated_earnings' => 30, 'page_views' => 0, 'clicks' => 0, 'impressions' => 0],
        ]);
        $revenue = $service->revenue($blog);
        $this->assertCount(6, $revenue['months']);
        $this->assertSame([0.0, 0.0, 0.0, 30.0, 0.0, 50.0], array_column($revenue['months'], 'earnings'));
        $this->assertSame(round(50 / 10 * $last->daysInMonth, 1), $revenue['forecast']);
        $this->assertSame(50.0, $revenue['rpm']);
        $this->assertSame(0.25, $revenue['ctr']);
        $this->assertSame(10.0, $revenue['cpc']);
    }

    public function test_ironman_revenue_total_label_and_down_color(): void
    {
        $this->actingAs(User::factory()->create());
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        app(ThemeService::class)->select('ironman', null);
        $day = now()->startOfMonth()->addDays(1);
        DB::table('google_adsense_site_daily')->insert([
            ['blog_id' => $blog->id, 'date' => $day->toDateString(), 'estimated_earnings' => 80],
            ['blog_id' => $blog->id, 'date' => $day->copy()->subMonthNoOverflow()->toDateString(), 'estimated_earnings' => 100],
        ]);

        // 収益サマリー：「合計」は金額の左。先月の同じ日まで比が減ったら、行の増減は赤（is-down。D-213-02）
        $this->get(route('home'))->assertOk()
            ->assertSeeInOrder(['<span class="hud-hero-unit">合計</span>', '<span class="hud-hero-value">¥80</span>'], false)
            ->assertSee('<span class="hud-row-delta is-down">-20%</span>', false)
            // 数字と単位を出す共通の部品（D-213-04）
            ->assertSee('js/blogos.js', false);

        // 時計の日付は時刻と同じ色（D-213-01）・流入元の % とよく読まれた記事の PV は値と同じ白（D-222-01）・単位は少し小さく（D-213-04）
        $header = file_get_contents(public_path('themes/ironman/css/components/header.css'));
        $this->assertMatchesRegularExpression('/\.site-clock-date \{[^}]*color: var\(--im-cyan-bright\)/', $header);
        $this->assertStringContainsString('.hud-detail-num small.hud-detail-unit { color: #fff; }', file_get_contents(public_path('themes/ironman/css/components/dashboard-wide.css')));
        $this->assertStringContainsString('.num-unit {', file_get_contents(public_path('css/blogos.css')));
        $this->assertStringContainsString('function initUnits()', file_get_contents(public_path('js/blogos.js')));
    }
}
