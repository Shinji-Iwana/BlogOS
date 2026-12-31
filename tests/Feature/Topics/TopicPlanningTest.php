<?php

namespace Tests\Feature\Topics;

use App\Enums\AiGenerationStatus;
use App\Enums\KeywordType;
use App\Enums\SuggestionStatus;
use App\Models\AiGeneration;
use App\Models\ArticleKeyword;
use App\Models\Blog;
use App\Models\Category;
use App\Models\Page;
use App\Models\Post;
use App\Models\TopicSuggestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 記事の企画（D-40）。
 */
class TopicPlanningTest extends TestCase
{
    use RefreshDatabase;

    protected Blog $blog;

    protected Category $js;

    protected Category $basic;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.openai.key' => null]);
        $this->blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true, 'quality_profile' => 'si-note']);
        $this->js = Category::create(['blog_id' => $this->blog->id, 'wordpress_id' => 10, 'name' => 'JavaScript', 'slug' => 'js']);
        $this->basic = Category::create(['blog_id' => $this->blog->id, 'wordpress_id' => 11, 'name' => '基礎', 'slug' => 'js-basic', 'parent_id' => $this->js->id]);
        Category::create(['blog_id' => $this->blog->id, 'wordpress_id' => 12, 'name' => 'Event（イベント操作）', 'slug' => 'js-event', 'parent_id' => $this->js->id]);

        $post = Post::create(['blog_id' => $this->blog->id, 'wordpress_id' => 24, 'title_raw' => 'JavaScriptとは？【JavaScript入門】', 'status' => 'publish', 'link' => 'https://blog.example.test/js/js-basic/24.html', 'normalized_path' => '/js/js-basic/24.html']);
        $post->categories()->attach($this->basic->id);
        ArticleKeyword::create(['blog_id' => $this->blog->id, 'post_id' => $post->id, 'keyword' => 'JavaScript とは', 'keyword_type' => KeywordType::Main->value]);
        Page::create(['blog_id' => $this->blog->id, 'wordpress_id' => 2063, 'title_raw' => 'JavaScript 基礎ロードマップ', 'status' => 'publish', 'link' => 'https://blog.example.test/js/js-basic.html', 'normalized_path' => '/js/js-basic.html',
            'content_raw' => '<div class="roadmap-step"><h3>ステップ1：導入</h3></div><div class="roadmap-step"><h3>ステップ2：文法</h3></div>']);

        foreach ([['javascript 変数', 30, 25.0], ['javascript とは', 10, 5.0]] as [$query, $impressions, $position]) {
            DB::table('google_search_console_query_daily')->insert([
                'blog_id' => $this->blog->id, 'date' => now()->subDays(5)->toDateString(), 'page_url' => $post->link, 'page_url_hash' => sha1($post->link),
                'post_id' => $post->id, 'query' => $query, 'query_hash' => sha1($query), 'clicks' => 0, 'impressions' => $impressions, 'position' => $position,
            ]);
        }

        $this->actingAs(User::factory()->create());
    }

    /**
     * カテゴリごとの記事種類（D-83-01）：親の行は子を含めた小計。件数から、そのカテゴリ・記事種類の記事の一覧を開ける
     */
    public function test_article_type_matrix_by_category(): void
    {
        $basicPost = Post::where('wordpress_id', 24)->sole();
        \App\Models\ArticleManagement::create(['blog_id' => $this->blog->id, 'post_id' => $basicPost->id, 'article_type' => 'acquisition', 'article_subtype' => 'know']);
        $event = Category::where('slug', 'js-event')->sole();
        $doPost = Post::create(['blog_id' => $this->blog->id, 'wordpress_id' => 30, 'title_raw' => 'addEventListenerの使い方', 'status' => 'publish', 'link' => 'https://blog.example.test/js/js-event/30.html']);
        $doPost->categories()->attach($event->id);
        \App\Models\ArticleManagement::create(['blog_id' => $this->blog->id, 'post_id' => $doPost->id, 'article_type' => 'acquisition', 'article_subtype' => 'do']);
        $revenue = Post::create(['blog_id' => $this->blog->id, 'wordpress_id' => 31, 'title_raw' => 'JavaScript入門書のおすすめ', 'status' => 'publish', 'link' => 'https://blog.example.test/js/31.html']);
        $revenue->categories()->attach($this->js->id);
        \App\Models\ArticleManagement::create(['blog_id' => $this->blog->id, 'post_id' => $revenue->id, 'article_type' => 'revenue']);
        // 下書き・未登録の記事
        Post::create(['blog_id' => $this->blog->id, 'wordpress_id' => 32, 'title_raw' => '下書き', 'status' => 'draft', 'link' => 'https://blog.example.test/?p=32'])->categories()->attach($event->id);
        Post::create(['blog_id' => $this->blog->id, 'wordpress_id' => 33, 'title_raw' => '未登録の記事', 'status' => 'publish', 'link' => 'https://blog.example.test/js/js-event/33.html'])->categories()->attach($event->id);
        // 子ロードマップの固定ページは、カテゴリと同じスラッグで数える
        $roadmap = Page::where('wordpress_id', 2063)->sole();
        $roadmap->update(['slug' => 'js-basic']);
        \App\Models\ArticleManagement::create(['blog_id' => $this->blog->id, 'page_id' => $roadmap->id, 'article_type' => 'child_roadmap']);

        $matrix = app(\App\Services\Topics\ArticleTypeMatrixService::class)->build($this->blog);
        $rows = collect($matrix['rows'])->keyBy(fn ($row) => $row['category']->slug);
        $this->assertSame(1, $rows['js-basic']['counts']['acquisition:know']);
        $this->assertSame(1, $rows['js-basic']['counts']['child_roadmap']);
        $this->assertSame(['acquisition:do' => 1, 'unregistered' => 1], array_filter($rows['js-event']['counts']));
        // 親の行は、自分と子の記事の小計
        $this->assertSame(5, $rows['js']['total']);
        $this->assertSame(1, $rows['js']['counts']['revenue']);
        $this->assertSame(5, $matrix['total']);
        $this->assertEqualsWithDelta(0.2, $matrix['revenue_ratio'], 0.0001);
        $this->assertTrue($matrix['revenue_over']);

        $this->get(route('topics.index'))->assertOk()
            ->assertSee('<h2>カテゴリごとの記事種類', false)
            ->assertSee('収益記事の割合が目安（10%）を超えています。')
            ->assertSee(e(route('articles.index', ['type' => 'posts', 'category_id' => $this->js->id, 'kind' => 'revenue'])), false);

        // 件数から開く記事の一覧は、そのカテゴリ（子を含む）・記事種類で絞る（一覧パネルの「検索条件」の表に出す。D-153-15）
        $this->get(route('articles.index', ['type' => 'posts', 'category_id' => $this->js->id, 'kind' => 'acquisition:do']))->assertOk()
            ->assertSee('<tr><th>カテゴリ</th><td>JavaScript / ', false)
            ->assertSee('<tr><th>記事種類</th><td>集客記事</td></tr>', false)
            ->assertSee('addEventListenerの使い方')->assertDontSee('JavaScript入門書のおすすめ');
        $this->get(route('articles.index', ['type' => 'posts', 'kind' => 'unregistered']))->assertOk()
            ->assertSee('未登録の記事')->assertDontSee('addEventListenerの使い方');

        // ロードマップは、固定ページの一覧をカテゴリと同じスラッグで絞って開く（D-83-03）
        $this->get(route('topics.index'))->assertOk()
            ->assertSee(e(route('articles.index', ['type' => 'pages', 'category_id' => $this->basic->id, 'kind' => 'child_roadmap'])), false);
        Page::create(['blog_id' => $this->blog->id, 'wordpress_id' => 2070, 'title_raw' => 'ほかのロードマップ', 'status' => 'publish', 'slug' => 'other', 'link' => 'https://blog.example.test/other.html']);
        $this->get(route('articles.index', ['type' => 'pages', 'category_id' => $this->js->id, 'kind' => 'child_roadmap']))->assertOk()
            ->assertSee('JavaScript 基礎ロードマップ')->assertDontSee('ほかのロードマップ');
    }

    public function test_article_planning_creates_suggestions_with_duplicate_notes(): void
    {
        $this->get(route('topics.index'))->assertOk()
            ->assertSee('Event（イベント操作）：0記事')   // 記事の少ないカテゴリ
            ->assertSee('javascript 変数');              // 記事が合っていない検索語句（25位）

        $this->post(route('topics.store'), ['selected_blog_id' => $this->blog->id, 'category_id' => $this->basic->id, 'unit' => 'articles', 'execution_method' => 'manual'])->assertRedirect();
        $generation = AiGeneration::sole();
        $this->assertStringContainsString('子カテゴリの、まだ記事にしていない内容', $generation->input);
        $this->assertStringContainsString('JavaScriptとは？【JavaScript入門】（メインキーワード：JavaScript とは）', $generation->input);
        $this->assertStringContainsString('ステップ2：文法', $generation->input);
        $this->assertStringContainsString('javascript 変数：30／0／25', $generation->input);
        $this->assertStringContainsString('- 基礎（js-basic）：1記事', $generation->input);

        $output = "```json\n" . json_encode(['summary' => '文法の抜けを埋める', 'categories' => [], 'articles' => [
            ['title' => '変数とは？値を入れる箱【JavaScript入門】', 'main_keyword' => 'JavaScript 変数', 'sub_keywords' => ['let'], 'search_intent' => '変数の意味を知りたい', 'article_type' => 'acquisition', 'article_subtype' => 'know', 'roadmap_step' => 'ステップ2：文法', 'priority' => 'high', 'reason' => '検索語句「javascript 変数」の順位が低い', 'sources' => ['https://developer.mozilla.org/ja/docs/Web/JavaScript']],
            ['title' => 'JavaScriptとは何か', 'main_keyword' => 'JavaScript とは', 'priority' => 'low', 'reason' => '重複'],
        ]], JSON_UNESCAPED_UNICODE) . "\n```";
        $this->post(route('ai.generations.submit', ['id' => $generation->id]), ['selected_blog_id' => $this->blog->id, 'output' => $output, 'model' => 'gpt-6-luna'])->assertSessionHasNoErrors();
        $this->assertSame(AiGenerationStatus::Succeeded, $generation->fresh()->status);

        $suggestions = TopicSuggestion::orderBy('id')->get();
        $this->assertCount(2, $suggestions);
        $this->assertSame($this->basic->id, $suggestions[0]->category_id);
        $this->assertNull($suggestions[0]->duplicate_note);
        $this->assertStringContainsString('メインキーワードが同じ記事があります', (string) $suggestions[1]->duplicate_note);

        $this->get(route('topics.index'))->assertOk()->assertSee('変数とは？値を入れる箱');
        // 重複の可能性は、記事案詳細に出す（確認待ちのパネルはなくした。D-159-01）
        $this->get(route('topics.show', ['id' => $suggestions[0]->id]))->assertOk()->assertSee('<th>重複の可能性</th>', false);

        // 採用すると、新規記事の画面に値を入れて開ける
        $this->post(route('topics.review', ['id' => $suggestions[0]->id]), ['selected_blog_id' => $this->blog->id, 'action' => 'accept'])->assertRedirect();
        $this->assertSame(SuggestionStatus::Accepted, $suggestions[0]->fresh()->status);
        $this->get(route('ai.generations.create', \App\Support\TopicLinks::newArticle($suggestions[0]->fresh())))->assertOk()
            ->assertSee('value="JavaScript 変数"', false)
            ->assertSee('記事の企画の案：変数とは？値を入れる箱');
    }

    /**
     * 記事の企画は、記事の案だけを扱う（D-155-03）：単位の選択はなく（いつも記事の案）、カテゴリは子カテゴリを親の名前ごとにまとめて選ぶ。
     * 記事の案だけを出す（子カテゴリの案は出さない）。確認待ち・採用のパネルはなくした（D-159-01）。根拠の URL は記事案詳細で切らずに全部出す（D-155-01）。上のリンクにカテゴリの立ち上げはない（D-157-02）
     */
    public function test_planning_screen_handles_only_article_suggestions(): void
    {
        $longUrl = 'https://developer.mozilla.org/ja/docs/Web/API/EventTarget/addEventListener#options_parameter_and_passive_listeners';
        TopicSuggestion::create(['blog_id' => $this->blog->id, 'category_id' => $this->basic->id, 'type' => 'article', 'title' => '変数とは？', 'priority' => 'high', 'status' => SuggestionStatus::Pending, 'sources' => [$longUrl]]);
        TopicSuggestion::create(['blog_id' => $this->blog->id, 'category_id' => $this->js->id, 'type' => 'category', 'title' => 'Array（配列操作）', 'slug' => 'js-array', 'priority' => 'high', 'status' => SuggestionStatus::Pending]);

        $html = $this->get(route('topics.index'))->assertOk()->getContent();
        $this->assertStringContainsString('<input type="hidden" name="unit" value="articles">', $html);
        $this->assertStringNotContainsString('name="unit" value="categories"', $html);
        $this->assertStringNotContainsString('親カテゴリの、足りない子カテゴリ', $html);
        $this->assertStringNotContainsString('足りない子カテゴリの案では、使いません。', $html);
        $this->assertStringContainsString('<p><a href="' . route('categories.suggestions.index') . '">子カテゴリ案一覧</a> / <a href="' . route('drafts.index') . '">編集案一覧</a></p>', $html);
        $this->assertStringNotContainsString('カテゴリの立ち上げ', $html);
        // 子カテゴリは、親カテゴリの名前ごとにまとめる（親カテゴリそのものは選べない）
        $this->assertMatchesRegularExpression('#<optgroup label="JavaScript">(?:(?!</optgroup>).)*<option value="' . $this->basic->id . '" >基礎（1記事）</option>#us', $html);
        preg_match('#<select name="category_id">(.*?)</select>#s', $html, $select);
        $this->assertStringNotContainsString('<option value="' . $this->js->id . '"', $select[1]);
        // 「確認待ちの記事の案」「採用した記事の案」のパネルは、なくした（D-159-01）。記事の案は一覧パネルに出す
        $this->assertStringNotContainsString('確認待ちの記事の案', $html);
        $this->assertStringNotContainsString('採用した記事の案', $html);
        $this->assertStringContainsString('変数とは？', $html);
        $this->assertStringNotContainsString('Array（配列操作）', $html);
        // 根拠の URL は、記事案詳細で切らずに全部出す（D-155-01）
        $suggestion = TopicSuggestion::where('title', '変数とは？')->first();
        $this->assertStringContainsString('>' . $longUrl . '</a>', $this->get(route('topics.show', ['id' => $suggestion->id]))->assertOk()->getContent());
    }

    /**
     * 記事の案の一覧（D-156-01〜03）：確認待ちの表の上に、条件パネル＋一覧パネル（記事の案。最初は確認待ちだけ）。
     * 一覧パネルのアイコンは 企画 → DB → 表示項目。DB は、種類が記事の案の DB確認の一覧を開く（子カテゴリ案一覧は、子カテゴリの案）。
     * 「企画」は、子カテゴリの企画と同じ形の AI のポップアップ（画面に「AIで企画する」の欄は置かない）
     */
    public function test_article_suggestion_list_and_planning_popup(): void
    {
        config(['services.openai.key' => null]);
        $make = fn (array $values) => TopicSuggestion::create($values + ['blog_id' => $this->blog->id, 'category_id' => $this->basic->id, 'type' => 'article', 'priority' => 'high', 'status' => SuggestionStatus::Pending]);
        $make(['title' => '変数とは？']);
        $make(['title' => '定数とは？', 'status' => SuggestionStatus::Accepted]);
        $make(['category_id' => $this->js->id, 'type' => 'category', 'title' => 'Array（配列操作）', 'slug' => 'js-array']);
        $make(['category_id' => $this->js->id, 'title' => '配列とは？']);

        $response = $this->get(route('topics.index'))->assertOk();
        $html = $response->getContent();
        $this->assertStringNotContainsString('<legend>AIで企画する</legend>', $html);
        // 一覧パネルは、カテゴリごとの記事種類のパネルの上（確認待ち・採用のパネルはなくした。D-159-01）
        $this->assertStringContainsString('<section class="panel list-panel" id="list-topic-suggestions-panel">', $html);
        $panel = substr($html, strpos($html, 'id="list-topic-suggestions-panel"'));
        $panel = substr($panel, 0, strpos($panel, '</section>'));
        $this->assertStringContainsString('変数とは？', $panel);
        $this->assertStringContainsString('配列とは？', $panel);
        $this->assertStringNotContainsString('定数とは？', $panel);
        $this->assertStringNotContainsString('Array（配列操作）', $panel);
        $this->assertStringContainsString('<p class="list-count">全 2件</p>', $panel);
        // アイコン：企画 → DB（種類が記事の案） → 表示項目
        $db = route('database.blogos-db.index', ['table' => 'topic_suggestions']) . '?' . http_build_query(['searched' => 1, 'f' => ['base.status' => ['pending'], 'base.type' => ['article']]]);
        $this->assertMatchesRegularExpression('#<span class="panel-title-text">一覧</span>.*?data-modal-open="topic-planning-modal" data-modal-mode="ai" title="企画".*?<a href="' . preg_quote(e($db), '#') . '" class="btn-secondary panel-icon-button panel-icon-link" title="DB（記事の題材の提案一覧）".*?data-modal-open="list-topic-suggestions-settings"#su', $panel);
        $carried = $this->get($db)->assertOk()->viewData('list');
        $this->assertSame(['pending'], $carried->filters()['base.status']['values']);
        $this->assertSame(['article'], $carried->filters()['base.type']['values']);
        // 子カテゴリ案一覧の DB は、種類が子カテゴリの案
        $this->assertStringContainsString(e(route('database.blogos-db.index', ['table' => 'topic_suggestions']) . '?' . http_build_query(['searched' => 1, 'f' => ['base.status' => ['pending'], 'base.type' => ['category']]])), $this->get(route('categories.suggestions.index'))->getContent());

        // 「企画」のポップアップ：子カテゴリの企画と同じ形（項目だけ違う）。単位は記事の案
        $this->assertStringContainsString('<div id="topic-planning-modal" class="blog-switch-modal site-modal" data-modal-mode="ai" >', $html);
        $modal = substr($html, strpos($html, '<div id="topic-planning-modal"'));
        $this->assertStringContainsString('<input type="hidden" name="_form" value="topic-planning">', $modal);
        $this->assertStringContainsString('<input type="hidden" name="unit" value="articles">', $modal);
        $this->assertStringContainsString('<span class="modal-label">記事種類の指定', $modal);
        $this->assertStringContainsString('<legend>実行方式</legend>', $modal);
        $this->assertStringContainsString('<p class="text-muted ai-modal-note">Web検索ありの API 実行で、1回あたり約 <span class="num-unit">$</span>0.05 です。</p>', $modal);
        $this->assertStringContainsString('<p class="text-muted">選んだカテゴリの、まだ記事にしていない内容の案を出します。</p>', $modal);
        // 画面の名前は「記事案一覧」。表示項目のポップアップの題名は「記事案一覧表示項目」
        $this->assertStringContainsString('<h1>記事案一覧</h1>', $html);
        $this->assertStringContainsString('記事案一覧表示項目', $html);

        // 「このカテゴリを企画する」から開いたときは、そのカテゴリを選んでポップアップを開く
        $html = $this->get(route('topics.index', ['category_id' => $this->basic->id]))->getContent();
        $this->assertMatchesRegularExpression('#id="topic-planning-modal"[^>]*data-modal-autoopen#', $html);
        $this->assertStringContainsString('<option value="' . $this->basic->id . '" selected>基礎', $html);

        // 送ると AI の実行を作る。誤りのときは、ポップアップを開いて誤りを出す
        $this->from(route('topics.index'))->post(route('topics.store'), [
            'selected_blog_id' => $this->blog->id, '_form' => 'topic-planning', 'unit' => 'articles', 'category_id' => $this->basic->id, 'execution_method' => 'manual',
        ])->assertRedirect();
        $this->assertSame(1, \App\Models\AiGeneration::count());
        $this->from(route('topics.index'))->post(route('topics.store'), [
            'selected_blog_id' => $this->blog->id, '_form' => 'topic-planning', 'unit' => 'articles', 'category_id' => $this->basic->id, 'execution_method' => 'unknown',
        ])->assertRedirect(route('topics.index'));
        $this->assertMatchesRegularExpression('#id="topic-planning-modal"[^>]*data-modal-autoopen#', $this->get(route('topics.index'))->getContent());
    }

    /**
     * 記事種類の指定（D-83-04）：集客記事の細分類・収益記事を指定して企画する
     */
    public function test_planning_with_article_kind_including_revenue(): void
    {
        $post = Post::where('wordpress_id', 24)->sole();
        \App\Models\ArticleManagement::create(['blog_id' => $this->blog->id, 'post_id' => $post->id, 'article_type' => 'acquisition', 'article_subtype' => 'know']);

        // 集客記事の細分類を指定：その種類の案だけを出させ、対象のカテゴリの記事種類の内訳を渡す。今ある記事の一覧にも記事種類を出す
        $this->post(route('topics.store'), ['selected_blog_id' => $this->blog->id, 'category_id' => $this->basic->id, 'unit' => 'articles', 'article_kind' => 'acquisition:compare', 'execution_method' => 'manual'])->assertRedirect();
        $input = AiGeneration::sole()->input;
        $this->assertStringContainsString('# 記事種類の指定', $input);
        $this->assertStringContainsString('- 対象のカテゴリの記事種類の内訳：集客記事（Know記事） 1件', $input);
        $this->assertStringContainsString('- 指定：集客記事（Compare記事（比較記事））（article_type は acquisition、article_subtype は compare）', $input);
        $this->assertStringContainsString('- ［集客記事（Know記事）］JavaScriptとは？【JavaScript入門】', $input);
        $this->assertStringNotContainsString('比べる教材の候補', $input);
        AiGeneration::query()->delete();

        // 収益記事を指定：比べる教材の候補（教材ID）と、集客記事の番号を渡す
        $book = \App\Models\Material::forceCreate(['blog_id' => $this->blog->id, 'kind' => 'book', 'status' => 'active', 'name' => 'いちばんやさしいJavaScriptの教本', 'summary' => '初心者向けの入門書']);
        $udemy = \App\Models\Material::forceCreate(['blog_id' => $this->blog->id, 'kind' => 'udemy', 'status' => 'active', 'name' => 'JavaScript完全入門', 'summary' => '動画で学ぶ入門講座']);
        DB::table('material_categories')->insert([['material_id' => $book->id, 'category_id' => $this->js->id], ['material_id' => $udemy->id, 'category_id' => $this->js->id]]);

        $this->post(route('topics.store'), ['selected_blog_id' => $this->blog->id, 'category_id' => $this->basic->id, 'unit' => 'articles', 'article_kind' => 'revenue', 'execution_method' => 'manual'])->assertRedirect();
        $generation = AiGeneration::sole();
        $this->assertStringContainsString('- 指定：収益記事（article_type は revenue、article_subtype は null）', $generation->input);
        $this->assertStringContainsString('1つのテーマにつき1記事', $generation->input);
        $this->assertStringContainsString("- 教材ID {$book->id}：書籍「いちばんやさしいJavaScriptの教本」", $generation->input);
        $this->assertStringContainsString("- ［記事の番号 {$post->id}］［集客記事（Know記事）］JavaScriptとは？", $generation->input);

        // 違う記事種類で返ってきても、指定の記事種類で保存する。教材・投稿は、このブログにある番号だけ残す
        $output = "```json\n" . json_encode(['summary' => '入門書を比べる', 'categories' => [], 'articles' => [
            ['title' => 'JavaScript入門書のおすすめ｜初心者向けの選び方', 'main_keyword' => 'JavaScript 入門書 おすすめ', 'article_type' => 'acquisition', 'article_subtype' => 'know', 'priority' => 'high', 'reason' => '入門書を探す読者が多い',
                'material_ids' => [$book->id, (string) $udemy->id, 99999], 'link_from_post_ids' => [$post->id, 99999]],
        ]], JSON_UNESCAPED_UNICODE) . "\n```";
        $this->post(route('ai.generations.submit', ['id' => $generation->id]), ['selected_blog_id' => $this->blog->id, 'output' => $output, 'model' => 'gpt-6-luna'])->assertSessionHasNoErrors();

        $suggestion = TopicSuggestion::sole();
        $this->assertSame('revenue', $suggestion->article_type);
        $this->assertNull($suggestion->article_subtype);
        $this->assertSame([$book->id, $udemy->id], $suggestion->material_ids);
        $this->assertSame([$post->id], $suggestion->link_post_ids);

        // 記事案詳細に、比べる教材とリンクを置く集客記事を出す（確認待ちのパネルはなくした。D-159-01）
        $this->get(route('topics.show', ['id' => $suggestion->id]))->assertOk()
            ->assertSeeInOrder(['JavaScript入門書のおすすめ', '<th>比べる教材</th>', 'いちばんやさしいJavaScriptの教本', 'JavaScript完全入門', '<th>リンクを置く集客記事</th>', 'JavaScriptとは？【JavaScript入門】'], false);

        // 子カテゴリの案（親カテゴリの企画）では、記事種類の指定を使わない
        AiGeneration::query()->delete();
        $this->post(route('topics.store'), ['selected_blog_id' => $this->blog->id, 'category_id' => $this->js->id, 'unit' => 'categories', 'article_kind' => 'revenue', 'execution_method' => 'manual'])->assertRedirect();
        $this->assertStringContainsString('- 指定：なし', AiGeneration::sole()->input);
    }

    /**
     * 記事案詳細（D-158-01）：記事案一覧の ID から開く。「詳細」パネルに項目名と値の表（DB のアイコンだけ）、表の下の右端に
     * 「この案で新規記事を作る」と、確認待ちのときだけ「採用」「見送り」。採用・見送りの後は、この画面に戻る。子カテゴリの案・ほかのブログの案は開けない
     */
    public function test_article_suggestion_detail(): void
    {
        $longUrl = 'https://developer.mozilla.org/ja/docs/Web/JavaScript/Reference/Statements/let#temporal_dead_zone_tdz';
        $suggestion = TopicSuggestion::create(['blog_id' => $this->blog->id, 'category_id' => $this->basic->id, 'type' => 'article', 'title' => '変数とは？', 'main_keyword' => 'JavaScript 変数',
            'sub_keywords' => ['let', 'const'], 'article_type' => 'acquisition', 'article_subtype' => 'know', 'priority' => 'high', 'reason' => '変数の記事がない', 'sources' => [$longUrl], 'status' => SuggestionStatus::Pending]);
        $category = TopicSuggestion::create(['blog_id' => $this->blog->id, 'category_id' => $this->js->id, 'type' => 'category', 'title' => 'Array（配列操作）', 'slug' => 'js-array', 'status' => SuggestionStatus::Pending]);

        // 一覧の ID は、記事案詳細を開く
        $this->assertStringContainsString('<a href="' . route('topics.show', ['id' => $suggestion->id]) . '">' . $suggestion->id . '</a>', $this->get(route('topics.index'))->getContent());

        $html = $this->get(route('topics.show', ['id' => $suggestion->id]))->assertOk()->getContent();
        $this->assertStringContainsString('<h1>記事案：変数とは？</h1>', $html);
        $this->assertStringContainsString('<p><a href="' . route('topics.index') . '">記事案一覧</a></p>', $html);
        $this->assertStringContainsString('title="DB（記事の題材の提案詳細）"', $html);
        $this->assertSeeInOrderHtml($html, ['<th>ID</th>', '<th>カテゴリ</th>', 'JavaScript', '<th>記事の案</th>', '変数とは？', '<th>メインキーワード</th>', 'JavaScript 変数', '<th>サブキーワード</th>', 'let / const',
            '<th>記事種類</th>', '集客記事', '<th>優先度</th>', '高', '<th>根拠</th>', '>' . $longUrl . '</a>', '<th>状態</th>', '確認待ち', '</table>',
            '<div class="panel-actions">', 'この案で新規記事を作る</a>', 'value="accept"', '採用</button>', 'value="reject"', '見送り</button>', '</div>', '</section>']);
        $this->assertStringNotContainsString('<th>比べる教材</th>', $html);

        // 採用すると、この画面に戻り、「採用」「見送り」は出さない（「この案で新規記事を作る」は残す）
        $this->from(route('topics.show', ['id' => $suggestion->id]))
            ->post(route('topics.review', ['id' => $suggestion->id]), ['selected_blog_id' => $this->blog->id, 'action' => 'accept'])
            ->assertRedirect(route('topics.show', ['id' => $suggestion->id]));
        $html = $this->get(route('topics.show', ['id' => $suggestion->id]))->getContent();
        $this->assertStringContainsString('この案で新規記事を作る</a>', $html);
        $this->assertStringNotContainsString('value="accept"', $html);

        // 子カテゴリの案・ない案は開けない
        $this->get(route('topics.show', ['id' => $category->id]))->assertNotFound();
        $this->get(route('topics.show', ['id' => 999999]))->assertNotFound();
    }

    /**
     * $html の中に、$parts が順に出るか
     *
     * @param list<string> $parts
     */
    private function assertSeeInOrderHtml(string $html, array $parts): void
    {
        $position = 0;
        foreach ($parts as $part) {
            $found = strpos($html, $part, $position);
            $this->assertNotFalse($found, "見つからない（順に）：{$part}");
            $position = $found + strlen($part);
        }
    }

    /**
     * 子カテゴリの企画（D-149-01）：子カテゴリの案だけを作る。AI が最初に書く記事の案（first_articles）を返しても、記事の案は作らない（D-157-01）
     */
    public function test_category_planning_creates_only_category_suggestions(): void
    {
        $this->post(route('topics.store'), ['selected_blog_id' => $this->blog->id, 'category_id' => $this->js->id, 'unit' => 'categories', 'execution_method' => 'manual'])->assertRedirect();
        $generation = AiGeneration::sole();
        $this->assertStringContainsString('親カテゴリの、足りない子カテゴリ', $generation->input);
        // AIへの指示：1つの子カテゴリには1つのテーマだけ・今の子カテゴリと範囲を重ねない。最初に書く記事の案（first_articles）は出させない（D-149-01）
        $this->assertStringContainsString('1つの子カテゴリには、1つのテーマだけにしてください。「・」や「と」でつないだ、2つ以上の機能・概念をまとめないでください。迷ったら分けてください。', $generation->input);
        $this->assertStringContainsString('今の子カテゴリと、範囲が重ならないようにしてください。', $generation->input);
        $this->assertStringContainsString('子カテゴリの案は、3〜8件にしてください', $generation->input);
        $this->assertStringNotContainsString('first_articles', $generation->input);

        $output = json_encode(['summary' => 'ok', 'articles' => [], 'categories' => [
            ['name' => 'Array（配列操作）', 'slug' => 'js-array', 'scope' => '配列の操作', 'position' => '基礎の後', 'priority' => 'high', 'reason' => '配列は必須',
                'first_articles' => [['title' => '配列とは？【JavaScript入門】', 'main_keyword' => 'JavaScript 配列'], ['title' => 'mapの使い方【JavaScript入門】', 'main_keyword' => 'JavaScript map']]],
            ['name' => 'Event（イベント操作）', 'slug' => 'js-event', 'first_articles' => []],
        ]], JSON_UNESCAPED_UNICODE);
        $this->post(route('ai.generations.submit', ['id' => $generation->id]), ['selected_blog_id' => $this->blog->id, 'output' => $output, 'model' => 'gpt-6-luna'])->assertSessionHasNoErrors();

        $category = TopicSuggestion::where('type', 'category')->where('slug', 'js-array')->sole();
        $this->assertSame(0, TopicSuggestion::where('type', 'article')->count());
        $this->assertSame('同じ名前・スラッグのカテゴリが既にあります。', TopicSuggestion::where('slug', 'js-event')->sole()->duplicate_note);

        // 子カテゴリの案を見送る
        $this->post(route('topics.review', ['id' => $category->id]), ['selected_blog_id' => $this->blog->id, 'action' => 'reject'])->assertRedirect();
        $this->assertSame(SuggestionStatus::Rejected, $category->fresh()->status);

        // 企画し直すと、同じカテゴリ・同じ種類の確認待ちの案は置き換える
        $this->post(route('topics.store'), ['selected_blog_id' => $this->blog->id, 'category_id' => $this->js->id, 'unit' => 'categories', 'execution_method' => 'manual']);
        $second = AiGeneration::latest('id')->first();
        $this->post(route('ai.generations.submit', ['id' => $second->id]), ['selected_blog_id' => $this->blog->id, 'output' => $output, 'model' => 'gpt-6-luna']);
        $this->assertSame(SuggestionStatus::Superseded, TopicSuggestion::where('slug', 'js-event')->oldest('id')->first()->status);
    }
}
