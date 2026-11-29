<?php

namespace Tests\Feature\Categories;

use App\Enums\SuggestionStatus;
use App\Models\Blog;
use App\Models\Category;
use App\Models\TopicSuggestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 子カテゴリ案（/categories/suggestions。D-149-02）：確認待ちの子カテゴリの案のパネル。
 */
class CategorySuggestionTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_category_suggestions_are_listed(): void
    {
        $this->actingAs(User::factory()->create());
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $other = Blog::create(['home' => 'https://other.example.test', 'display_name' => 'Other Blog']);
        $js = Category::create(['blog_id' => $blog->id, 'wordpress_id' => 10, 'name' => 'JavaScript', 'slug' => 'js']);
        $aws = Category::create(['blog_id' => $blog->id, 'wordpress_id' => 20, 'name' => 'AWS', 'slug' => 'aws']);
        $make = fn (array $values) => TopicSuggestion::create($values + ['blog_id' => $blog->id, 'type' => 'category', 'status' => SuggestionStatus::Pending]);

        $low = $make(['category_id' => $js->id, 'title' => 'イベント', 'slug' => 'js-event', 'priority' => 'low']);
        $high = $make(['category_id' => $js->id, 'title' => '配列', 'slug' => 'js-array', 'priority' => 'high', 'scope' => '配列の操作を扱う', 'roadmap_step' => '基礎の後',
            'reason' => '配列の記事がない', 'duplicate_note' => '同じ名前・スラッグのカテゴリが既にあります。', 'sources' => ['https://developer.mozilla.org/ja/']]);
        $awsSuggestion = $make(['category_id' => $aws->id, 'title' => 'Lambda', 'slug' => 'aws-lambda', 'priority' => 'medium']);
        // 出さないもの：採用・見送りにした案、記事の案（子カテゴリの案の最初の記事の案を含む）、ほかのブログの案
        $make(['category_id' => $js->id, 'title' => '採用した案', 'slug' => 'js-accepted', 'status' => SuggestionStatus::Accepted]);
        $make(['category_id' => $js->id, 'title' => '見送った案', 'slug' => 'js-rejected', 'status' => SuggestionStatus::Rejected]);
        $make(['category_id' => $js->id, 'type' => 'article', 'title' => '最初の記事の案', 'parent_suggestion_id' => $high->id]);
        TopicSuggestion::create(['blog_id' => $other->id, 'type' => 'category', 'status' => SuggestionStatus::Pending, 'title' => 'ほかのブログの案', 'slug' => 'other']);

        $response = $this->get(route('categories.suggestions.index'))->assertOk();
        // 並び：親カテゴリはカテゴリ一覧と同じ順（AWS → JavaScript）、その中は優先度の順
        $this->assertSame([$awsSuggestion->id, $high->id, $low->id], collect($response->viewData('pending')->items())->pluck('id')->all());
        $response->assertSeeInOrder(['<h1>子カテゴリ案</h1>', 'カテゴリ一覧へ', '<span class="panel-title-text">確認待ちの子カテゴリの案</span>', '<p>表示件数：3件（親カテゴリ・優先度の順）</p>',
            '<th>親カテゴリ</th>', '<th>子カテゴリの案</th>', '優先度</th>', '<th>理由・重複</th>'], false)
            ->assertSee('<strong>配列</strong>（js-array）', false)
            ->assertSee('配列の操作を扱う')
            ->assertSee('位置：基礎の後')
            ->assertSee('重複の可能性：同じ名前・スラッグのカテゴリが既にあります。')
            ->assertSee('<a href="' . route('categories.show', ['id' => $js->id]) . '">JavaScript</a>', false)
            ->assertSee('action="' . route('topics.review', ['id' => $high->id]) . '"', false)
            ->assertDontSee('採用した案')
            ->assertDontSee('見送った案')
            ->assertDontSee('最初の記事の案')
            ->assertDontSee('ほかのブログの案');

        // 採用・見送りは、記事の企画と同じ送り先。送った後は、この画面に戻る
        $this->from(route('categories.suggestions.index'))
            ->post(route('topics.review', ['id' => $low->id]), ['selected_blog_id' => $blog->id, 'action' => 'reject'])
            ->assertRedirect(route('categories.suggestions.index'));
        $this->assertSame(SuggestionStatus::Rejected, $low->fresh()->status);
        $this->assertSame(2, $this->get(route('categories.suggestions.index'))->viewData('pending')->total());

        // カテゴリ一覧の上のリンクから開く
        $this->get(route('categories.index'))->assertOk()->assertSee('<a href="' . route('categories.suggestions.index') . '">子カテゴリ案</a>', false);
    }

    public function test_empty_state(): void
    {
        $this->actingAs(User::factory()->create());
        Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);

        $this->get(route('categories.suggestions.index'))->assertOk()->assertSee('確認待ちの子カテゴリの案はありません。');
    }
}
