<?php

namespace Tests\Feature;

use App\Jobs\RunScheduledTaskJob;
use App\Models\Blog;
use App\Models\ScheduledTaskRun;
use App\Models\User;
use App\Models\WordPressComponent;
use App\Services\Dashboard\AiCrewService;
use App\Services\Dashboard\ScheduleRowsService;
use App\Services\ThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * トップページの定期実行のパネル：AI の稼働状況の「同期」が数える裏の処理の詳しい版（ironman テーマ。D-211）
 */
class ScheduleRowsTest extends TestCase
{
    use RefreshDatabase;

    protected Blog $blog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        app(ThemeService::class)->select('ironman', null);
        config(['queue.default' => 'database']);
    }

    protected function taskRun(string $key, string $status, string $finished, string $trigger = 'scheduled'): ScheduledTaskRun
    {
        return ScheduledTaskRun::create([
            'task_key' => $key, 'trigger' => $trigger, 'status' => $status, 'pending_jobs' => 0,
            'started_at' => now()->parse($finished)->subMinute(), 'finished_at' => now()->parse($finished),
        ]);
    }

    protected function job(string $payload, bool $reserved): void
    {
        DB::table('jobs')->insert([
            'queue' => 'default', 'payload' => $payload, 'attempts' => 0, 'created_at' => now()->getTimestamp(),
            'reserved_at' => $reserved ? now()->getTimestamp() : null, 'available_at' => now()->getTimestamp(),
        ]);
    }

    protected function rows(): array
    {
        return app(ScheduleRowsService::class)->build(app(\App\Services\Dashboard\DashboardDataService::class)->notices());
    }

    public function test_rows_are_ordered_running_waiting_failed_attention_then_newest(): void
    {
        // 最後の結果：成功（新しい順）・失敗
        $this->taskRun('model:prune', 'succeeded', '-3 hours');
        $this->taskRun('backup:create', 'succeeded', '-1 hours');
        $this->taskRun('pagespeed:measure', 'failed', '-5 hours');
        // 公開停止のプラグインは要対応（失敗と同じく必ず出す。失敗の後）
        $this->taskRun('wordpress:check-updates', 'succeeded', '-30 minutes');
        WordPressComponent::create(['blog_id' => $this->blog->id, 'type' => 'plugin', 'slug' => 'old-plugin', 'name' => 'Old Plugin', 'wporg_state' => 'closed']);
        // 動いている処理：WordPress との同期（処理中）・Google の取得の即時実行（開始待ち）。AI の処理は数えない
        $this->job(json_encode(['displayName' => 'App\\Jobs\\SyncBlogJob', 'data' => ['command' => '']]), true);
        $this->job(json_encode(['displayName' => RunScheduledTaskJob::class, 'data' => ['command' => serialize(new RunScheduledTaskJob('google:fetch'))]]), false);
        DB::table('jobs')->insert(['queue' => 'ai', 'payload' => json_encode(['displayName' => 'App\\Jobs\\RunAiApiJob']), 'attempts' => 0, 'created_at' => now()->getTimestamp(), 'reserved_at' => now()->getTimestamp(), 'available_at' => now()->getTimestamp()]);

        $schedule = $this->rows();

        $this->assertSame(['blogs:sync', 'google:fetch', 'pagespeed:measure', 'wordpress:check-updates', 'backup:create', 'model:prune'], array_slice(array_column($schedule['rows'], 'key'), 0, 6));
        $this->assertSame(['実行中', '待機中', '失敗', '要対応', '成功', '成功'], array_slice(array_column($schedule['rows'], 'value'), 0, 6));
        $this->assertCount(3, $schedule['shown']);
        // 全体の数は13件全体の最後の結果で数える（失敗 1・要対応 1）
        $this->assertSame(13, $schedule['total']);
        $this->assertSame(2, $schedule['error']);
        $this->assertSame('error', $schedule['state']);

        // AI の稼働状況の同期と、動いている数がそろう
        $this->assertSame(['running' => 1, 'waiting' => 1], app(AiCrewService::class)->status()['members']['sync']);

        // トップページ：3つの行（右に状態）
        $this->get(route('home'))->assertOk()
            ->assertSeeInOrder(['hud-schedule-panel', 'WordPress との同期', '実行中', 'Google のデータの取得', '待機中', 'PageSpeed Insights の測定', '失敗', '定期実行履歴'], false)
            ->assertSee('data-run="running"', false)
            ->assertDontSee('data-task="wordpress:check-updates"', false);

        // 開いている間の読み直し（10秒ごと）：中身を入れ替える HTML と判定
        $this->getJson(route('api.reactor.status'))->assertOk()
            ->assertJsonPath('schedule.state', 'error')
            ->assertJsonPath('crew.members.sync', ['running' => 1, 'waiting' => 1]);
        $this->assertStringContainsString('data-task="google:fetch"', $this->getJson(route('api.reactor.status'))->json('schedule.html'));
    }

    public function test_failure_turns_back_to_success_after_next_success(): void
    {
        $this->taskRun('pagespeed:measure', 'failed', '-2 days');
        $this->assertSame(['pagespeed:measure', '失敗'], [$this->rows()['rows'][0]['key'], $this->rows()['rows'][0]['value']]);

        // 後で同じ処理が成功すれば、成功に戻る（失敗が出続けない）
        $this->taskRun('pagespeed:measure', 'succeeded', '-1 days', 'manual');
        $row = collect($this->rows()['rows'])->firstWhere('key', 'pagespeed:measure');
        $this->assertSame(['done', '成功', 'ok'], [$row['kind'], $row['value'], $row['state']]);
        $this->assertStringContainsString('（今すぐ実行）', $row['note']);
        // （定期実行が26時間以上動いていないと、止まっている疑いで要対応になるため、ほかの定期実行を最近動かしておく）
        $this->taskRun('model:prune', 'succeeded', '-10 minutes');
        $this->assertSame('ok', $this->rows()['state']);
    }

    public function test_sync_panel_placement_and_link(): void
    {
        // PC・ワイドモニター：上から時計回りに 立案・執筆・検閲・採点・作図・同期・調査・会話（D-211-02）
        $css = file_get_contents(public_path('themes/ironman/css/components/dashboard-panels.css'));
        $this->assertStringContainsString('.hud-crew-panel[data-crew="design"] { --crew-x: 0px; --crew-y: 256px; }', $css);
        $this->assertStringContainsString('.hud-crew-panel[data-crew="sync"] { --crew-x: -232.5px; --crew-y: 193px; }', $css);
        $this->assertStringContainsString('.hud-crew-panel[data-crew="research"] { --crew-x: -272px; --crew-y: 0px; }', $css);
        // iPad：下の4つは左から 同期・調査・作図・会話
        $this->assertStringContainsString('.hud-crew-panel[data-crew="sync"] { --crew-x: calc(-12px - var(--w) * 1.5);', $css);
        $this->assertStringContainsString('.hud-crew-panel[data-crew="research"] { --crew-x: calc(-4px - var(--w) / 2);', $css);
        $this->assertStringContainsString('.hud-crew-panel[data-crew="design"] { --crew-x: calc(4px + var(--w) / 2);', $css);
        // 同期のパネルと定期実行のパネルをつなぐ線。同期が動いている間は、定期実行のパネルも乗せたときと同じにする
        $this->assertStringContainsString('.hud-panel.is-crew-linked > .hud-panel-flow { opacity: 1; }', $css);
        $crew = file_get_contents(public_path('themes/ironman/js/dashboard/crew.js'));
        $this->assertStringContainsString("schedule.classList.toggle('is-crew-linked', busy);", $crew);
        $this->assertStringContainsString('hud-schedule-link', $crew);
    }
}
