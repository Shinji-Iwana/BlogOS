<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\User;
use App\Services\Voice\VoiceTools;
use App\Support\MenuItems;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * D-173：記事案一覧は、メニューの「記事」から外し、投稿一覧・固定ページ一覧の上のリンクから開く。声では今までどおり開ける
 */
class TopicsLinkMoveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $this->actingAs(User::factory()->create());
    }

    public function test_posts_and_pages_list_link_to_topics(): void
    {
        $link = '<a href="' . route('topics.index') . '">記事案一覧</a>';

        foreach (['posts', 'pages'] as $type) {
            $this->get(route('articles.index', ['type' => $type]))->assertOk()->assertSee($link, false);
        }
    }

    public function test_menu_no_longer_has_topics_but_voice_does(): void
    {
        $urls = [];
        foreach (MenuItems::groups(true) as $group) {
            foreach ($group['links'] as $item) {
                $urls[] = $item['url'] ?? null;
            }
        }
        $this->assertNotContains(route('topics.index'), $urls);
        $this->assertContains(route('articles.index', ['type' => 'posts']), $urls);

        $screens = app(VoiceTools::class)->screens(true);
        $this->assertSame(route('topics.index'), $screens['topics.index']['url']);
    }
}
