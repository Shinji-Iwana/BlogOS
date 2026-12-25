<?php

namespace Tests\Feature;

use App\Enums\AiBatchItemStatus;
use App\Enums\AiBatchStatus;
use App\Models\AiBatch;
use App\Models\AiBatchItem;
use App\Models\AiGeneration;
use App\Models\Blog;
use App\Models\Post;
use App\Models\User;
use App\Services\Dashboard\AiCrewService;
use App\Services\ThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * トップページの AI の稼働状況（ironman テーマ。D-164-03）
 */
class AiCrewTest extends TestCase
{
    use RefreshDatabase;

    protected Blog $blog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
    }

    protected function generation(string $purpose, array $attributes = []): AiGeneration
    {
        return AiGeneration::create($attributes + [
            'blog_id' => $this->blog->id, 'purpose' => $purpose, 'execution_method' => 'api', 'model' => 'gpt-6-luna',
            'template_key' => 'x', 'template_version' => '1', 'input' => 'x', 'status' => 'running',
        ]);
    }

    public function test_sync_member_follows_running_sync_run(): void
    {
        // 同期：定期実行のパネルの「同期を実行中です」と同じ判定にする（Queue を通さない同期も、動いているとする。D-210-01）
        config(['queue.default' => 'sync']);
        $run = \App\Models\SyncRun::create(['blog_id' => $this->blog->id, 'trigger' => 'scheduled', 'status' => 'running', 'started_at' => now()]);

        $this->assertSame(['running' => 1, 'waiting' => 0], app(AiCrewService::class)->status()['members']['sync']);
        $this->assertSame('running', app(\App\Services\Sync\SyncStatusService::class)->forBlog($this->blog)['state']);
        // 開いた後に始まった同期も、10秒ごとの読み直しで定期実行のパネルに出す（D-210-02）
        $this->getJson(route('api.reactor.status'))->assertOk()->assertJsonPath('sync', 'running')->assertJsonPath('crew.members.sync.running', 1);
        app(ThemeService::class)->select('ironman', null);
        $this->get(route('home'))->assertOk()->assertSee("document.addEventListener('blogos:reactor-status', (event) => begin(event.detail && event.detail.sync));", false);

        // 同期のロックの時間を過ぎて「実行中」のまま残った記録は、どちらも動いているとしない
        $run->update(['started_at' => now()->subSeconds(\App\Services\Sync\SyncService::LOCK_SECONDS + 60)]);

        $this->assertSame(['running' => 0, 'waiting' => 0], app(AiCrewService::class)->status()['members']['sync']);
        $this->assertSame('idle', app(\App\Services\Sync\SyncStatusService::class)->forBlog($this->blog)['state']);
    }

    public function test_counts_running_and_waiting_by_member(): void
    {
        // 執筆：送り始めた改修 1・まだ送っていない新規記事 1（Queue の順番待ち・1分あたりの上限での待ち）
        $this->generation('revision', ['started_at' => now()->subMinute()]);
        $this->generation('new_article');
        // 採点：送り始めた品質診断 1。検閲：送り始めた検閲 1（D-164-04）
        $this->generation('proofreading', ['started_at' => now()]);
        $this->generation('quality_diagnosis', ['started_at' => now()]);
        // 数えないもの：終わった・手動実行の回答待ち・止まったとみなすもの（送り始めてから Job の時間切れを過ぎた）
        $this->generation('quality_diagnosis', ['status' => 'succeeded', 'started_at' => now()]);
        $this->generation('quality_diagnosis', ['execution_method' => 'manual', 'status' => 'waiting_output']);
        $this->generation('image_design', ['started_at' => now()->subHours(2)]);

        // 作図：まとめて実行の待機中の記事（実行中のまとめて実行だけ）
        $post = Post::create(['blog_id' => $this->blog->id, 'wordpress_id' => 1, 'title_raw' => 'a', 'status' => 'publish', 'content_raw' => '', 'link' => 'https://blog.example.test/1']);
        foreach ([AiBatchStatus::Running, AiBatchStatus::Cancelled] as $status) {
            $batch = AiBatch::create([
                'blog_id' => $this->blog->id, 'purpose' => 'material_research', 'trigger' => 'manual', 'target' => 'all', 'model' => 'gpt-6-luna',
                'reasoning_effort' => 'medium', 'status' => $status, 'total_count' => 2,
            ]);
            foreach ([AiBatchItemStatus::Pending, AiBatchItemStatus::Pending] as $itemStatus) {
                AiBatchItem::create(['ai_batch_id' => $batch->id, 'post_id' => $post->id, 'status' => $itemStatus]);
            }
        }

        // 同期：AI 以外の裏の処理（処理中 1・開始待ち 1。再試行の待ちで開始の時刻が先のものは数えない。AI の Queue は数えない）
        $job = ['payload' => '{}', 'attempts' => 0, 'created_at' => now()->getTimestamp()];
        DB::table('jobs')->insert([
            $job + ['queue' => 'default', 'reserved_at' => now()->getTimestamp(), 'available_at' => now()->getTimestamp()],
            $job + ['queue' => 'pagespeed', 'reserved_at' => null, 'available_at' => now()->getTimestamp()],
            $job + ['queue' => 'default', 'reserved_at' => null, 'available_at' => now()->addHour()->getTimestamp()],
            $job + ['queue' => 'ai', 'reserved_at' => null, 'available_at' => now()->getTimestamp()],
        ]);
        config(['queue.default' => 'database']);

        $status = app(AiCrewService::class)->status();

        $this->assertSame(['running' => 1, 'waiting' => 1], $status['members']['write']);
        $this->assertSame(['running' => 1, 'waiting' => 0], $status['members']['score']);
        $this->assertSame(['running' => 0, 'waiting' => 2], $status['members']['research']);
        $this->assertSame(['running' => 0, 'waiting' => 0], $status['members']['design']);
        $this->assertSame(['running' => 1, 'waiting' => 1], $status['members']['sync']);
        $this->assertSame(['running' => 1, 'waiting' => 0], $status['members']['review']);
        // AI の同時に動く数（同期は入れない）
        $this->assertSame(3, $status['ai']);
        $this->assertSame(2, $status['lanes']);

        // 開いている間に読む状態（10秒ごと。js/dashboard/crew.js）
        $this->getJson(route('api.reactor.status'))->assertOk()
            ->assertJsonPath('crew.members.write', ['running' => 1, 'waiting' => 1])
            ->assertJsonPath('crew.ai', 3);

        // トップページ：役ごとのパネル（左から 立案 → 執筆 → 検閲 → 採点 → 調査 → 作図 → 同期 → 会話）
        app(ThemeService::class)->select('ironman', null);
        $this->get(route('home'))->assertOk()
            // 見出しの帯（AI CREW 稼働状況・同時に動く数）は、トップページでは出さない（D-206-01）
            ->assertSee('aria-label="AI の稼働状況"', false)
            ->assertDontSee('AI CREW')
            ->assertSee('<svg class="hud-connectors hud-crew-connectors"', false)
            ->assertSeeInOrder(['data-crew="plan"', 'data-crew="write"', 'data-crew="review"', 'data-crew="score"', 'data-crew="research"', 'data-crew="design"', 'data-crew="sync"', 'data-crew="talk"'], false)
            ->assertSee('data-crew="write" data-crew-state="running"', false)
            ->assertSee('data-crew="research" data-crew-state="waiting"', false)
            ->assertSee('data-crew="plan" data-crew-state="rest"', false)
            ->assertSee('images/crew/rest.png', false)
            ->assertSee('執筆中')
            ->assertSee('順番待ち')
            ->assertSee('js/dashboard/crew.js', false);
    }

    public function test_script_and_style(): void
    {
        $script = file_get_contents(public_path('themes/ironman/js/script.js'));
        // 10秒ごとの読み直しを、稼働状況のパネルにも知らせる
        $this->assertStringContainsString("document.dispatchEvent(new CustomEvent('blogos:reactor-status', { detail: status }));", $script);

        $crew = file_get_contents(public_path('themes/ironman/js/dashboard/crew.js'));
        $this->assertStringContainsString("document.addEventListener('blogos:reactor-status'", $crew);
        // 会話は、音声の操作中かで切り替える
        $this->assertStringContainsString("const VOICES = ['voice-listening', 'voice-thinking', 'voice-speaking'];", $crew);

        $css = file_get_contents(public_path('themes/ironman/css/components/crew.css'));
        // 動いているパネルは、いつもマウスを乗せたときの見た目。休憩中・順番待ちは、ロード中の表示と同じ黒で暗くし、動かさない
        $this->assertMatchesRegularExpression('/\[data-crew-state="running"\] > \.hud-panel-flow \{\s*opacity: 1;/', $css);
        $this->assertMatchesRegularExpression('/\[data-crew-state="waiting"\]::before \{[^}]*background: rgba\(0, 0, 0, 0\.6\);/', $css);
        $this->assertMatchesRegularExpression('/\[data-crew-state="waiting"\] > \.hud-panel-flow path \{\s*animation-play-state: paused !important;/', $css);
        $this->assertStringContainsString('@import url("components/crew.css");', file_get_contents(public_path('themes/ironman/css/style.css')));

        foreach (['plan', 'write', 'review', 'score', 'research', 'design', 'sync', 'talk', 'rest'] as $key) {
            $this->assertFileExists(public_path("themes/ironman/images/crew/{$key}.png"));
        }
    }
}
