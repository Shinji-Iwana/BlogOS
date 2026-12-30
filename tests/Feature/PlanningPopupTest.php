<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 「企画」のポップアップ（共通の AI のポップアップ partials/ai-modal。D-172）：
 * ・教材の企画（以前の画面「AIで新しい教材の候補を探す」）を、教材一覧の一覧パネルと、教材案一覧の「新しい教材の候補」パネルの「企画」のアイコンから開く
 * ・記事の企画を、投稿一覧の一覧パネルの「企画」のアイコンからも開く
 */
class PlanningPopupTest extends TestCase
{
    use RefreshDatabase;

    protected Blog $blog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $this->actingAs(User::factory()->create());
        Category::create(['blog_id' => $this->blog->id, 'wordpress_id' => 30, 'name' => 'JavaScript', 'slug' => 'js']);
    }

    public function test_material_discovery_popup_opens_from_material_list_and_suggestions(): void
    {
        $icon = 'data-modal-open="material-discovery-modal" data-modal-mode="ai" title="企画"';

        // 教材一覧：一覧パネルの題名の行に「企画」のアイコン。ポップアップは共通の AI のポップアップ
        $this->get(route('materials.index'))->assertOk()
            ->assertSeeInOrder(['<span class="panel-title-text">一覧</span>', $icon], false)
            ->assertSee('<div id="material-discovery-modal" class="blog-switch-modal site-modal" data-modal-mode="ai"', false)
            ->assertSee('教材の企画')
            ->assertSee('action="' . route('materials.discover.store') . '"', false)
            ->assertSee('<input type="hidden" name="_form" value="material-discovery">', false)
            ->assertSee('name="category_id" required', false)
            ->assertSee('name="count"', false)
            ->assertSee('<legend>実行方式</legend>', false)
            ->assertDontSee('AIで新しい教材の候補を探す</a>', false);

        // 教材案一覧：候補が0件でも「新しい教材の候補」のパネル（共通の一覧パネル。D-197-01）を出し、「企画」のアイコンを置く
        $this->get(route('materials.suggestions.index'))->assertOk()
            ->assertSeeInOrder(['id="list-material-candidates-panel"', '<span class="panel-title-text">新しい教材の候補</span>', $icon, '<p class="list-count">全 0<span class="num-unit">件</span></p>', 'ありません。'], false)
            ->assertSee('id="material-discovery-modal"', false)
            ->assertDontSee('<span class="panel-title-text">教材の情報の案', false);

        // 以前の画面はなくした（同じ URL は送り先だけ）
        $this->get('/materials/discover')->assertStatus(405);
    }

    public function test_material_discovery_errors_reopen_the_popup(): void
    {
        // 誤り（カテゴリを選んでいない）は、送った画面に戻り、ポップアップを開いたまま中に出す
        foreach ([route('materials.index'), route('materials.suggestions.index')] as $from) {
            $html = $this->from($from)->followingRedirects()->post(route('materials.discover.store'), [
                '_form' => 'material-discovery', 'execution_method' => 'manual', 'selected_blog_id' => $this->blog->id,
            ])->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<div id="material-discovery-modal" class="blog-switch-modal site-modal" data-modal-mode="ai"\s+data-modal-autoopen/', $html);
            $this->assertMatchesRegularExpression('/id="material-discovery-modal".*?<ul class="text-error">\s*<li>/s', $html);
        }
    }

    public function test_topic_planning_popup_opens_from_post_list(): void
    {
        $this->get(route('articles.index', ['type' => 'posts']))->assertOk()
            ->assertSeeInOrder(['<span class="panel-title-text">一覧</span>', 'data-modal-open="topic-planning-modal" data-modal-mode="ai" title="企画"'], false)
            ->assertSee('id="topic-planning-modal"', false)
            ->assertSee('記事の企画')
            ->assertSee('action="' . route('topics.store') . '"', false)
            ->assertSee('<option value="' . Category::first()->id . '"', false);

        // 固定ページ一覧には置かない
        $this->get(route('articles.index', ['type' => 'pages']))->assertOk()
            ->assertDontSee('topic-planning-modal', false);

        // 記事案一覧は、今までどおり
        $this->get(route('topics.index'))->assertOk()
            ->assertSee('data-modal-open="topic-planning-modal"', false)
            ->assertSee('id="topic-planning-modal"', false);
    }
}
