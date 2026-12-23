<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\ScheduledTaskRun;
use App\Models\User;
use App\Models\WordPressComponent;
use App\Services\Dashboard\DashboardOverviewService;
use App\Services\Dashboard\DashboardStatusService;
use App\Services\ThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * トップページの状態のパネルと、アークリアクターの色（D-49-07）。数字のパネルの判定（D-206）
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
            // 同期・定期実行・WordPress は、定期実行のパネルの行にまとめた（D-206-01）
            ->assertSeeInOrder(['定期実行', 'WordPress との同期', 'WordPress の更新の確認', '公開停止のプラグイン 1件', '定期実行履歴'])
            // 左の列：記事ステータス・SEOスコア・教材・提携、右の列：アクセス解析・収益サマリー・AI の残高・DB の使用率（D-206-01）
            ->assertSeeInOrder(['記事ステータス', '内部リンク切れ', '投稿一覧', 'SEOスコア', 'PageSpeed Insights情報', '教材・提携'])
            ->assertSeeInOrder(['アクセス解析（直近30日）', '収益サマリー', 'Google AdSense', 'A8.net', 'AI の残高', 'DB の使用率'])
            ->assertSee('images/revenue/adsense.svg', false)
            ->assertDontSee('内部リンクを確認する')
            // 入口（ARTICLES など）は、ヘッダーのメニューバーに出す（D-167-01）
            ->assertSee('<span class="site-menu-code">ARTICLES</span>', false)
            ->assertDontSee('hud-link-panel', false)
            // 同期のパネルに「今すぐ同期」のボタンは置かない（メニューの「設定 → 定期実行」の「即時実行」から。D-168-02）
            ->assertSee('id="sync-state"', false)
            ->assertDontSee('今すぐ同期')
            // アークリアクターから全てのパネルへ線を引く範囲（D-73-03）
            ->assertSee('<div class="hud-board">', false)
            ->assertSee('<svg class="hud-connectors"', false);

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
}
