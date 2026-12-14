<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\User;
use App\Services\Voice\VoiceTools;
use App\Support\DashboardLinks;
use App\Support\MenuItems;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 「AI実行履歴」「AIまとめて実行履歴」「WordPress反映履歴」を、メニューの「AI」「記事」から「履歴」に移し、
 * 画面の名前から「一覧」を外し、画面の上のリンクを外した（D-170）。
 */
class HistoryMenuMoveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_menu_items_moved_to_history(): void
    {
        $entryRoutes = array_column(array_merge(...array_column(DashboardLinks::GROUPS, 'links')), 'route');
        foreach (['ai.generations.index', 'ai.batches.index', 'push-operations.index'] as $route) {
            $this->assertNotContains($route, $entryRoutes);
        }

        // ブログを選んでいるときは「履歴」に出す（名前は画面の名前）
        $history = collect(MenuItems::groups(true))->firstWhere('key', 'history');
        $links = array_column($history['links'], 'url', 'label');
        $this->assertSame(route('push-operations.index'), $links['WordPress反映履歴']);
        $this->assertSame(route('ai.generations.index'), $links['AI実行履歴']);
        $this->assertSame(route('ai.batches.index'), $links['AIまとめて実行履歴']);
        $this->assertArrayNotHasKey('AI実行記録', $links);

        // ブログを選んでいないときは出さない（選択中のブログの画面のため）
        $labels = array_column(collect(MenuItems::groups(false))->firstWhere('key', 'history')['links'], 'label');
        $this->assertNotContains('AI実行履歴', $labels);
        $this->assertNotContains('AIまとめて実行履歴', $labels);
        $this->assertNotContains('WordPress反映履歴', $labels);
        $this->assertContains('アクティビティログ', $labels);

        // 声では今までどおり開ける
        $screens = app(VoiceTools::class)->screens(true);
        $this->assertSame(route('ai.generations.index'), $screens['ai.generations.index']['url']);
        $this->assertSame(route('ai.batches.index'), $screens['ai.batches.index']['url']);
        $this->assertSame(route('push-operations.index'), $screens['push-operations.index']['url']);
    }

    public function test_screens_are_renamed_and_top_links_removed(): void
    {
        Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);

        $this->get(route('ai.generations.index'))->assertOk()
            ->assertSee('<h1>AI実行履歴</h1>', false)
            ->assertDontSee('>AI実行履歴一覧</a>', false)
            ->assertDontSee('AIで記事の構成を作る')
            ->assertDontSee('AIの設定（自動の再評価）</a>', false);

        $this->get(route('ai.batches.index'))->assertOk()
            ->assertSee('<h1>AIまとめて実行履歴</h1>', false)
            ->assertDontSee('>AIまとめて実行履歴一覧</a>', false)
            ->assertDontSee('">品質診断をまとめて実行する</a>', false)
            ->assertDontSee('">記事改修をまとめて実行する</a>', false)
            ->assertDontSee('">管理情報の案をまとめて作る</a>', false);

        $this->get(route('push-operations.index'))->assertOk()
            ->assertSee('<h1>WordPress反映履歴</h1>', false)
            ->assertDontSee('<a href="' . route('drafts.index') . '">編集案一覧</a>', false);

        // ほかの画面のリンクも、今の画面の名前
        // 画面「AIの設定」はなくしたため、まとめて実行の画面の上のリンクは、定期実行「記事の再評価」の詳細（D-189-03）
        $this->get(route('ai.batches.create', ['mode' => 'quality_diagnosis']))->assertOk()
            ->assertSee('<a href="' . route('ai.batches.index') . '">AIまとめて実行履歴</a>', false)
            ->assertSee('<a href="' . route('scheduled-tasks.show', ['key' => 'ai:auto-reevaluate']) . '">記事の再評価（自動の再評価）</a>', false);
    }
}
