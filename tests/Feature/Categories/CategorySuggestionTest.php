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
        // カテゴリの立ち上げのリンクは、カテゴリ一覧の上からは外した（D-151-01）
        $this->get(route('categories.index'))->assertOk()
            ->assertSee('<p><a href="' . route('categories.suggestions.index') . '">子カテゴリ案</a></p>', false)
            ->assertDontSee('カテゴリの立ち上げ（新しいカテゴリを作る）');
    }

    /**
     * 「確認待ちの子カテゴリの案」パネルの右端の AI（OpenAI）のアイコン「企画」から、AI のモードのポップアップを開いて、子カテゴリの案を企画する（D-150-02）
     */
    public function test_planning_popup(): void
    {
        $this->actingAs(User::factory()->create());
        config(['services.openai.key' => null]);
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true, 'quality_profile' => 'si-note']);
        $js = Category::create(['blog_id' => $blog->id, 'wordpress_id' => 10, 'name' => 'JavaScript', 'slug' => 'js']);
        Category::create(['blog_id' => $blog->id, 'wordpress_id' => 11, 'name' => '基礎', 'slug' => 'js-basic', 'parent_id' => $js->id]);
        Category::create(['blog_id' => $blog->id, 'wordpress_id' => 12, 'name' => 'DOM', 'slug' => 'js-dom', 'parent_id' => $js->id]);
        $aws = Category::create(['blog_id' => $blog->id, 'wordpress_id' => 20, 'name' => 'AWS', 'slug' => 'aws']);

        $html = $this->get(route('categories.suggestions.index'))->assertOk()->getContent();
        // パネルの題名の行の右端のアイコン（ツールチップ「企画」）
        $this->assertMatchesRegularExpression('#<span class="panel-title-text">確認待ちの子カテゴリの案</span>\s*<span class="panel-title-icons">\s*<button type="button" class="btn-secondary panel-icon-button" data-modal-open="category-planning-modal" data-modal-mode="ai" title="企画" aria-label="企画"><svg#u', $html);
        // ポップアップ：送り先は記事の企画（単位は親カテゴリの、足りない子カテゴリ）。親カテゴリは、子カテゴリの数を付けて、カテゴリ一覧と同じ順
        $this->assertStringContainsString('<form method="POST" action="' . route('topics.store') . '">', $html);
        $this->assertStringContainsString('<input type="hidden" name="unit" value="categories">', $html);
        $this->assertStringContainsString('<input type="hidden" name="_form" value="category-planning">', $html);
        $this->assertMatchesRegularExpression('#<option value="' . $aws->id . '" >AWS（子カテゴリ 0個）</option>\s*<option value="' . $js->id . '" >JavaScript（子カテゴリ 2個）</option>#u', $html);
        $this->assertStringNotContainsString('>基礎（子カテゴリ', $html);
        $this->assertStringContainsString('選んだ親カテゴリの下に、足りない子カテゴリ（名前・スラッグ・範囲・ロードマップの中の位置）の案を出します。</p>', $html);
        $this->assertStringContainsString('Web検索ありの API 実行で、1回あたり約 $0.05 です。</p>', $html);
        // 初めて開いたときは、ポップアップを閉じたまま
        $this->assertDoesNotMatchRegularExpression('#id="category-planning-modal"[^>]*data-modal-autoopen#', $html);

        // 実行（手動実行）：記事の企画と同じく、AI の実行を作る
        $this->from(route('categories.suggestions.index'))->post(route('topics.store'), [
            'selected_blog_id' => $blog->id, '_form' => 'category-planning', 'unit' => 'categories', 'category_id' => $js->id, 'notes' => '', 'execution_method' => 'manual',
        ])->assertRedirect();
        $generation = \App\Models\AiGeneration::sole();
        $this->assertStringContainsString('親カテゴリの、足りない子カテゴリ', $generation->input);

        // 入力の誤りで戻ったときは、ポップアップを開いたままにして、中に誤りを出す
        $this->from(route('categories.suggestions.index'))->post(route('topics.store'), [
            'selected_blog_id' => $blog->id, '_form' => 'category-planning', 'unit' => 'categories', 'category_id' => $js->id, 'notes' => 'React に重点', 'execution_method' => 'unknown',
        ])->assertRedirect(route('categories.suggestions.index'));
        $html = $this->get(route('categories.suggestions.index'))->getContent();
        $this->assertMatchesRegularExpression('#id="category-planning-modal"[^>]*data-modal-autoopen#', $html);
        $this->assertStringContainsString('>React に重点</textarea>', $html);
        $this->assertMatchesRegularExpression('#<option value="' . $js->id . '" selected>JavaScript#u', $html);
    }

    public function test_empty_state(): void
    {
        $this->actingAs(User::factory()->create());
        Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);

        $this->get(route('categories.suggestions.index'))->assertOk()->assertSee('確認待ちの子カテゴリの案はありません。');
    }
}
