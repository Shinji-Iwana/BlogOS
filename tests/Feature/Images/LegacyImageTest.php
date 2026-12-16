<?php

namespace Tests\Feature\Images;

use App\Enums\SyncTrigger;
use App\Models\Blog;
use App\Models\BlogCredential;
use App\Models\Post;
use App\Models\User;
use App\Services\Sync\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Support\FakeWordPress;
use Tests\TestCase;

/**
 * 古い画像（/wp-content/img/）の移し替え（D-90）は、移し替えが済んだためなくした。
 * 画面「古い画像の移し替え」（/images/legacy。D-190-01）と、投稿詳細・固定ページ詳細の「古い画像の移し替え」パネルとその処理（D-194-01）。
 */
class LegacyImageTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_list_screen_is_removed(): void
    {
        $user = User::factory()->create();
        Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true, 'quality_profile' => 'si-note']);
        $this->actingAs($user);

        // 古い画像の移し替えの画面（/images/legacy）は、移し替えが済んだためなくした（D-190-01）
        $this->assertFalse(Route::has('images.legacy'));
        $this->get('/images/legacy')->assertNotFound();
        $this->get(route('images.index'))->assertOk()->assertDontSee('古い画像（/wp-content/img/）の移し替え');
    }

    public function test_legacy_panel_and_actions_are_removed(): void
    {
        $user = User::factory()->create();
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true, 'quality_profile' => 'si-note']);
        BlogCredential::create(['blog_id' => $blog->id, 'username' => 'admin', 'secret' => 'secret']);
        $wp = new FakeWordPress();
        $wp->lists['users'] = [FakeWordPress::user(1)];
        $wp->lists['posts'] = [FakeWordPress::post(100, ['content' => ['raw' => '<p><img src="/wp-content/img/b.png" alt=""></p>', 'rendered' => '']])];
        $wp->install();
        app(SyncService::class)->run($blog, SyncTrigger::Initial);
        $this->actingAs($user);

        // 本文に古い画像があっても、投稿詳細に「古い画像の移し替え」パネルは出さない（D-194-01）
        $post = Post::where('wordpress_id', 100)->sole();
        $this->get(route('articles.show', ['type' => 'posts', 'id' => $post->id]))->assertOk()
            ->assertDontSee('古い画像の移し替え')->assertDontSee('id="legacy-images"', false);
        // 取り込み・確認・登録・置き換えの処理もない
        foreach (['import', 'update', 'upload', 'replace', 'confirm'] as $action) {
            $this->assertFalse(Route::has('articles.legacy-images.' . $action), $action);
        }
        $this->post('/articles/posts/' . $post->id . '/legacy-images/import', ['selected_blog_id' => $blog->id])->assertNotFound();
        $this->assertFileDoesNotExist(app_path('Services/Images/LegacyImageService.php'));
    }
}
