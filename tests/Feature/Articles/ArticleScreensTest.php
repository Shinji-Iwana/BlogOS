<?php

namespace Tests\Feature\Articles;

use App\Enums\DraftState;
use App\Enums\PushState;
use App\Enums\SyncTrigger;
use App\Models\ArticleDraft;
use App\Models\ArticleKeyword;
use App\Models\ArticleManagement;
use App\Models\ArticleRelation;
use App\Models\Blog;
use App\Models\BlogCredential;
use App\Models\Histories\ArticleManagementHistory;
use App\Models\Post;
use App\Models\User;
use App\Models\WordPressPushOperation;
use App\Services\Sync\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeWordPress;
use Tests\TestCase;

/**
 * 記事・編集案・反映の画面（ARCHITECTURE 13-5・17章）。
 */
class ArticleScreensTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Blog $blog;

    protected FakeWordPress $wp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true, 'quality_profile' => 'si-note']);
        BlogCredential::create(['blog_id' => $this->blog->id, 'username' => 'admin', 'secret' => 'secret']);

        $this->wp = new FakeWordPress();
        $this->wp->lists['users'] = [FakeWordPress::user(1)];
        $this->wp->lists['categories'] = [FakeWordPress::term(10)];
        $this->wp->lists['pages'] = [FakeWordPress::page(50)];
        $this->wp->lists['posts'] = [
            FakeWordPress::post(100, ['categories' => [10], 'status' => 'draft', 'content' => ['raw' => '<p>行1</p>' . "\n" . '<a href="/post-101/">次</a>', 'rendered' => '']]),
            FakeWordPress::post(101),
        ];
        $this->wp->install();

        app(SyncService::class)->run($this->blog, SyncTrigger::Initial);
        $this->actingAs($this->user);
    }

    protected function selected(array $data = []): array
    {
        return array_merge(['selected_blog_id' => $this->blog->id], $data);
    }

    public function test_article_list_and_detail_render(): void
    {
        $post = Post::where('wordpress_id', 100)->sole();

        // 上のリンクは、もう一方の一覧の名前（末尾の「へ」は外した。D-159-07）
        $this->get(route('articles.index', ['type' => 'posts']))->assertOk()->assertSee('Title 100')
            ->assertSee('<a href="' . route('articles.index', ['type' => 'pages']) . '">固定ページ一覧</a>', false);
        $this->get(route('articles.index', ['type' => 'pages']))->assertOk()->assertSee('Title 50');
        $this->get(route('articles.show', ['type' => 'posts', 'id' => $post->id]))
            ->assertOk()
            ->assertSee('この記事からのリンク（1件）')
            // 内部リンクは、どちらが何かを列名で出す表（D-82-01）。パネルの幅いっぱいで、2つの列は同じ幅（D-82-05）
            ->assertSeeInOrder(['<h2>この記事から', 'table-layout:fixed', '<col style="width:50%;"><col style="width:50%;">', '<th>リンクの文字', '<th>リンク先の記事', '<td>次</td>',
                '<h2>この記事への', 'table-layout:fixed', '<th>リンク元の記事', '<th>リンクの文字'], false)
            // 一番上の表：ステータスは日本語、公開日・更新日とカテゴリ・タグは1行ずつ（D-82-05）
            ->assertSee('<td title="draft">下書き</td>', false)
            ->assertSeeInOrder(['>公開日</th>', '>更新日</th>', '>カテゴリ</th>', '>タグ</th>'], false)
            // Googleの指標：直近28日とその前の28日を列に分け、検索のクリック・表示回数は1行ずつ
            ->assertSeeInOrder(['<h2>Googleの指標</h2>', '直近28日', 'その前の28日', '>検索のクリック</th>', '>検索の表示回数</th>'], false)
            ->assertDontSee('括弧内はその前の28日')
            // 管理情報（記事種類の選択肢など）は、管理情報詳細の編集のポップアップへ移した（D-185-04）
            ->assertDontSee('親ロードマップ')
            // 上のリンクは「投稿一覧」。DB の値と変更履歴は、「詳細」パネルの DB のアイコンから開く（D-159-03）
            ->assertSee('<a href="' . route('articles.index', ['type' => 'posts']) . '">投稿一覧</a>', false)
            ->assertDontSee('DBの値と変更履歴')
            ->assertDontSee('一覧に戻る')
            ->assertSeeInOrder(['<span class="panel-title-text">詳細</span>', 'title="削除"', 'href="' . route('database.blogos-db.show', ['table' => 'posts', 'id' => $post->id]) . '"', 'title="DB（投稿詳細）"'], false);

        // 固定ページ：上のリンクは「固定ページ一覧」、DB のアイコンは固定ページの詳細（D-159-03）
        $page = \App\Models\Page::where('title_raw', 'Title 50')->first();
        $this->get(route('articles.show', ['type' => 'pages', 'id' => $page->id]))->assertOk()
            ->assertSee('<a href="' . route('articles.index', ['type' => 'pages']) . '">固定ページ一覧</a>', false)
            ->assertDontSee('DBの値と変更履歴')
            ->assertSee('href="' . route('database.blogos-db.show', ['table' => 'pages', 'id' => $page->id]) . '" class="btn-secondary panel-icon-button panel-icon-link" title="DB（固定ページ詳細）"', false);

        // リンク先の記事では、この記事へのリンクに、リンク元の記事とリンクの文字を列に分けて出す
        $target = Post::where('wordpress_id', 101)->sole();
        $this->get(route('articles.show', ['type' => 'posts', 'id' => $target->id]))->assertOk()
            ->assertSeeInOrder(['<h2>この記事への', '<th>リンク元の記事', '>Title 100</a>', '<td>次</td>'], false);
        $this->get(route('articles.show', ['type' => 'posts', 'id' => $post->id, 'related_q' => 'Title 101']))
            ->assertOk()->assertSee('追加');
    }

    public function test_article_media_are_shown_like_image_list(): void
    {
        $post = Post::where('wordpress_id', 100)->sole();
        $media = \App\Models\Media::forceCreate(['blog_id' => $this->blog->id, 'wordpress_id' => 700, 'title_raw' => 'DOM の図', 'alt_text' => 'DOM の木構造',
            'source_url' => 'https://blog.example.test/wp-content/uploads/dom.png', 'mime_type' => 'image/png', 'width' => 800, 'height' => 450]);
        \Illuminate\Support\Facades\DB::table('article_media')->insert([
            ['blog_id' => $this->blog->id, 'post_id' => $post->id, 'source_url' => 'https://blog.example.test/wp-content/uploads/dom.png', 'wordpress_media_id' => 700, 'media_id' => $media->id],
            ['blog_id' => $this->blog->id, 'post_id' => $post->id, 'source_url' => 'https://example.org/banner.gif', 'wordpress_media_id' => null, 'media_id' => null],
        ]);

        // 画像の一覧と同じく、画像を並べ、下にメディアの情報を出す（D-82-02）
        $this->get(route('articles.show', ['type' => 'posts', 'id' => $post->id]))->assertOk()
            ->assertSee('<img src="https://blog.example.test/wp-content/uploads/dom.png" alt="DOM の木構造"', false)
            ->assertSee('<a href="' . route('database.blogos-db.show', ['table' => 'media', 'id' => $media->id]) . '">DOM の図</a>', false)
            ->assertSee('800×450 / image/png')
            ->assertSee('メディアの代替テキスト：DOM の木構造')
            ->assertSeeInOrder(['banner.gif', 'メディアが見つかりません（外部の画像など）']);
    }

    /**
     * 投稿詳細・固定ページ詳細の題名（記事のタイトル）の左に、アイキャッチの画像を出す（なければ出さない。D-188-01）
     */
    public function test_article_title_shows_featured_image(): void
    {
        $post = Post::where('wordpress_id', 100)->sole();
        $page = \App\Models\Page::where('wordpress_id', 50)->sole();
        $media = \App\Models\Media::forceCreate(['blog_id' => $this->blog->id, 'wordpress_id' => 700, 'title_raw' => 'JS', 'alt_text' => 'JavaScript のアイキャッチ',
            'source_url' => 'https://blog.example.test/wp-content/uploads/js.jpg', 'mime_type' => 'image/jpeg', 'width' => 1024, 'height' => 1024]);
        // 投稿は WordPress の番号だけ（メディアの ID がない）でも探す。固定ページはメディアの ID
        $post->forceFill(['featured_media_id' => null, 'wordpress_featured_media_id' => 700])->save();
        $page->forceFill(['featured_media_id' => $media->id, 'wordpress_featured_media_id' => 700])->save();

        $image = '<img class="article-title-eyecatch" src="https://blog.example.test/wp-content/uploads/js.jpg" alt="JavaScript のアイキャッチ" title="アイキャッチ（#700）">';
        foreach ([['posts', $post], ['pages', $page]] as [$type, $article]) {
            $this->get(route('articles.show', ['type' => $type, 'id' => $article->id]))->assertOk()
                ->assertSee('<h1 class="article-title">' . $image . '<span>', false);
        }

        // アイキャッチのない記事・WordPress で削除された画像は、画像を出さない
        $other = Post::where('wordpress_id', 101)->sole();
        $other->forceFill(['featured_media_id' => null, 'wordpress_featured_media_id' => 0])->save();
        $this->get(route('articles.show', ['type' => 'posts', 'id' => $other->id]))->assertOk()
            ->assertSee('<h1 class="article-title"><span>', false);
        $media->forceFill(['wordpress_deleted_at' => now()])->save();
        $this->get(route('articles.show', ['type' => 'posts', 'id' => $post->id]))->assertOk()
            ->assertDontSee('article-title-eyecatch', false);
    }

    public function test_pagination_renders_text_links_without_svg(): void
    {
        $paginator = new \Illuminate\Pagination\LengthAwarePaginator(range(1, 50), 120, 50, 2, ['path' => '/articles/posts']);
        $html = (string) $paginator->links();

        $this->assertStringContainsString('全120件中 51〜100件を表示', $html);
        $this->assertStringContainsString('« 前へ', $html);
        $this->assertStringContainsString('次へ »', $html);
        $this->assertStringContainsString('<strong aria-current="page">2</strong>', $html);
        $this->assertStringNotContainsString('<svg', $html);
    }

    public function test_full_draft_edit_and_push_flow(): void
    {
        $post = Post::where('wordpress_id', 100)->sole();

        $this->post(route('drafts.store'), $this->selected(['article_type' => 'posts', 'article_id' => $post->id, 'revision_scope' => 'minor']))
            ->assertRedirect();
        $draft = ArticleDraft::sole();

        $this->get(route('drafts.edit', ['id' => $draft->id]))->assertOk()->assertSee('Title 100');

        $this->put(route('drafts.update', ['id' => $draft->id]), $this->selected([
            'title_raw'              => '画面から変更',
            'content_raw'            => "<p>行1</p>\n<p>追加した行</p>",
            'excerpt_raw'            => '',
            'slug'                   => 'post-100',
            'status'                 => 'draft',
            'wordpress_category_ids' => [10],
            'revision_scope'         => 'minor',
        ]))->assertSessionHasNoErrors();

        $this->get(route('drafts.push.confirm', ['id' => $draft->id]))
            ->assertOk()
            ->assertSee('画面から変更')
            ->assertSee('+ &lt;p&gt;追加した行&lt;/p&gt;', false);

        // 承認のチェックがなければ反映しない
        $this->post(route('drafts.push.store', ['id' => $draft->id]), $this->selected())->assertSessionHasErrors('approved');
        $this->assertSame(0, WordPressPushOperation::count());

        $this->post(route('drafts.push.store', ['id' => $draft->id]), $this->selected(['approved' => 1]))
            ->assertRedirect(route('push-operations.show', ['id' => WordPressPushOperation::sole()->id]));

        $this->assertSame(PushState::Completed, WordPressPushOperation::sole()->state);
        $this->assertSame('画面から変更', $post->fresh()->title_raw);
        $this->assertSame(DraftState::Pushed, $draft->fresh()->state);

        $this->get(route('push-operations.show', ['id' => WordPressPushOperation::sole()->id]))->assertOk()->assertSee('反映が完了しました');
        $this->get(route('push-operations.index'))->assertOk();
    }

    public function test_publishing_requires_extra_confirmation(): void
    {
        $post = Post::where('wordpress_id', 100)->sole();
        $this->post(route('drafts.store'), $this->selected(['article_type' => 'posts', 'article_id' => $post->id]));
        $draft = ArticleDraft::sole();
        $draft->update(['status' => 'publish']);

        $this->post(route('drafts.push.store', ['id' => $draft->id]), $this->selected(['approved' => 1]))
            ->assertSessionHasErrors('confirmed_public');
        $this->assertSame(0, WordPressPushOperation::count());

        $this->post(route('drafts.push.store', ['id' => $draft->id]), $this->selected(['approved' => 1, 'confirmed_public' => 1]));
        $this->assertSame('publish', $post->fresh()->status);
    }

    public function test_new_article_draft_from_list(): void
    {
        $this->post(route('drafts.store'), $this->selected(['article_type' => 'pages']))->assertRedirect();

        $draft = ArticleDraft::sole();
        $this->assertTrue($draft->isNewArticle());
        $this->get(route('drafts.edit', ['id' => $draft->id]))->assertOk()->assertSee('新規の固定ページ');
    }

    public function test_new_article_buttons_open_ai_new_article_screen(): void
    {
        // 投稿一覧・固定ページ一覧の「新しい○○の編集案を作る」は、画面「AIの実行：新規記事作成」を開くだけ（記事の種類を選んでおく。D-189-01）。押しても編集案は作らない
        foreach (['posts' => '投稿', 'pages' => '固定ページ'] as $type => $label) {
            $url = route('ai.generations.create', ['mode' => 'new_article', 'target_type' => $label]);
            $this->get(route('articles.index', ['type' => $type]))->assertOk()
                ->assertSee('<a href="' . e($url) . '" class="button-link">新しい' . $label . 'の編集案を作る</a>', false)
                ->assertDontSee('action="' . route('drafts.store') . '"', false);
            $this->get($url)->assertOk()
                ->assertSee('<h1>AIの実行：新規記事作成</h1>', false)
                ->assertSee('<option selected>' . $label . '</option>', false);
        }
        $this->assertSame(0, ArticleDraft::count());
        // メニューの「AI」（「AIで新規記事の案を作る」など）はなくした（D-189-01・D-189-04）
        $this->assertNotContains('ai', array_column(\App\Support\DashboardLinks::GROUPS, 'key'));
    }

    public function test_article_push_operations_panel_is_common_list(): void
    {
        // 投稿詳細の「反映記録」パネルは、共通の一覧パネル（この記事の反映の記録だけ。新しい順。D-189-02）
        $post = Post::where('wordpress_id', 100)->firstOrFail();
        $other = Post::where('wordpress_id', 101)->firstOrFail();
        $make = fn (Post $target, string $state, string $message) => WordPressPushOperation::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'blog_id' => $this->blog->id, 'resource_type' => 'post', 'post_id' => $target->id, 'operation' => 'update', 'state' => $state, 'message' => $message]);
        $first = $make($post, 'completed', '一回目の反映');
        $second = $make($post, 'unknown', '二回目の反映');
        $make($other, 'completed', 'ほかの記事の反映');

        $response = $this->get(route('articles.show', ['type' => 'posts', 'id' => $post->id]))->assertOk();
        $list = $response->viewData('operations');
        $this->assertSame([$second->id, $first->id], collect($list->rows()->items())->pluck('__id')->all());
        $html = $response->getContent();
        preg_match('/<section class="panel list-panel" id="list-article-push-operations-panel">.*?<\/section>/s', $html, $panel);
        $this->assertNotEmpty($panel);
        $this->assertStringContainsString('<span class="panel-title-text">反映記録</span>', $panel[0]);
        // 「検索条件」（投稿：#ID）・全○件・ID のリンク（反映の記録の画面）・結果が確定していない記録の行は赤
        $this->assertMatchesRegularExpression('/<tr><th>投稿<\/th><td>#' . $post->id . '<\/td><\/tr>/', $panel[0]);
        $this->assertStringContainsString('<p class="list-count">全 2<span class="num-unit">件</span></p>', $panel[0]);
        $this->assertStringContainsString('href="' . route('push-operations.show', ['id' => $second->id]) . '"', $panel[0]);
        $this->assertStringContainsString('二回目の反映', $panel[0]);
        $this->assertStringNotContainsString('ほかの記事の反映', $panel[0]);
        $this->assertStringContainsString('row-error', $panel[0]);
        // DB のアイコンは、この記事の反映の記録の ID で、BlogOS の DB の一覧を開く
        $this->assertStringContainsString(e(route('database.blogos-db.index', ['table' => 'wordpress_push_operations']) . '?' . http_build_query(['searched' => 1, 'f' => ['base.id' => [(string) $first->id, (string) $second->id]]])), $panel[0]);
        $this->assertStringContainsString('action="' . route('list-settings.update', ['key' => 'article-push-operations']) . '"', $html);
        $this->assertStringNotContainsString('<h2>反映記録</h2>', $html);

        // 固定ページ：記録がなければ「ありません。」
        $page = \App\Models\Page::firstOrFail();
        $this->get(route('articles.show', ['type' => 'pages', 'id' => $page->id]))->assertOk()
            ->assertSee('<tr><th>固定ページ</th><td>#' . $page->id . '</td></tr>', false)
            ->assertSee('ありません。');
    }

    public function test_article_ai_generations_panel_is_common_list(): void
    {
        // 投稿詳細の「AI実行履歴」パネルは、共通の一覧パネル（この記事の AI の実行だけ。新しい順。D-194-02）。「品質評価」パネルの中のリンクの列挙はなくした
        $post = Post::where('wordpress_id', 100)->firstOrFail();
        $other = Post::where('wordpress_id', 101)->firstOrFail();
        $make = fn (Post $target, string $purpose) => \App\Models\AiGeneration::create(['blog_id' => $this->blog->id, 'post_id' => $target->id, 'purpose' => $purpose, 'execution_method' => 'manual', 'provider' => 'openai',
            'template_key' => $purpose, 'template_version' => '1.0.0', 'quality_common_version' => '1.3.0', 'input' => 'x', 'status' => 'succeeded']);
        $first = $make($post, 'quality_diagnosis');
        $second = $make($post, 'seo_analysis');
        $make($other, 'revision');

        $response = $this->get(route('articles.show', ['type' => 'posts', 'id' => $post->id]))->assertOk();
        $this->assertSame([$second->id, $first->id], collect($response->viewData('generationList')->rows()->items())->pluck('__id')->all());
        $html = $response->getContent();
        preg_match('/<section class="panel list-panel" id="list-article-ai-generations-panel">.*?<\/section>/s', $html, $panel);
        $this->assertNotEmpty($panel);
        $this->assertStringContainsString('<span class="panel-title-text">AI実行履歴</span>', $panel[0]);
        $this->assertStringContainsString('<p class="list-count">全 2<span class="num-unit">件</span></p>', $panel[0]);
        $this->assertStringContainsString('ID<span class="list-sort-icon" aria-label="降順">↓</span>', $panel[0]);
        $this->assertStringContainsString('href="' . route('ai.generations.show', ['id' => $second->id]) . '"', $panel[0]);
        $this->assertStringContainsString(\App\Enums\AiMode::SeoAnalysis->label(), $panel[0]);
        $this->assertStringContainsString('action="' . route('list-settings.update', ['key' => 'article-ai-generations']) . '"', $html);
        $this->assertStringNotContainsString('AI実行記録：', $html);
        // 品質評価パネルの後ろに置く
        $this->assertLessThan(strpos($html, 'id="list-article-ai-generations-panel"'), strpos($html, 'id="list-article-evaluations-panel"'));
    }

    public function test_conflict_resolution_take_in(): void
    {
        $post = Post::where('wordpress_id', 100)->sole();
        $this->post(route('drafts.store'), $this->selected(['article_type' => 'posts', 'article_id' => $post->id]));
        $draft = ArticleDraft::sole();

        $this->wp->lists['posts'][0]['title'] = ['raw' => 'WordPressで変更', 'rendered' => 'WordPressで変更'];
        $this->wp->lists['posts'][0]['modified_gmt'] = '2026-09-20T00:00:00';
        app(SyncService::class)->run($this->blog, SyncTrigger::Scheduled);

        $this->get(route('drafts.edit', ['id' => $draft->id]))->assertSee('競合の解消へ');
        $this->get(route('drafts.conflict.show', ['id' => $draft->id]))->assertOk()->assertSee('WordPressで変更');

        $this->post(route('drafts.conflict.resolve', ['id' => $draft->id]), $this->selected(['action' => 'take_in']))
            ->assertRedirect(route('drafts.edit', ['id' => $draft->id]));

        $this->assertSame('WordPressで変更', $post->fresh()->title_raw);
        $this->assertSame('2026-09-20 00:00:00', $draft->fresh()->base_wordpress_modified_gmt->format('Y-m-d H:i:s'));
        $this->assertSame(DraftState::Editing, $draft->fresh()->state);
        $this->get(route('drafts.edit', ['id' => $draft->id]))->assertDontSee('競合の解消へ');
    }

    public function test_discard_in_conflict_requires_confirmation(): void
    {
        $post = Post::where('wordpress_id', 100)->sole();
        $this->post(route('drafts.store'), $this->selected(['article_type' => 'posts', 'article_id' => $post->id]));
        $draft = ArticleDraft::sole();

        $this->post(route('drafts.conflict.resolve', ['id' => $draft->id]), $this->selected(['action' => 'discard']))
            ->assertSessionHasErrors('confirmed');
        $this->assertSame(DraftState::Editing, $draft->fresh()->state);
    }

    public function test_management_keywords_and_relations(): void
    {
        $post = Post::where('wordpress_id', 100)->sole();
        $other = Post::where('wordpress_id', 101)->sole();

        // 管理情報の行がない記事は、記事の詳細の「管理情報を作る」で行を作り、管理情報詳細を開く（D-185-04）
        $this->get(route('articles.show', ['type' => 'posts', 'id' => $post->id]))->assertOk()->assertSee('管理情報を作る')
            ->assertDontSee('<h2>管理情報</h2>', false)->assertDontSee('管理情報の変更履歴');
        $this->post(route('articles.management.store', ['type' => 'posts', 'id' => $post->id]), $this->selected())
            ->assertRedirect(route('managements.show', ['id' => ArticleManagement::sole()->id]));
        $this->assertSame(['__created'], ArticleManagementHistory::pluck('field')->all());
        // 2回押しても、行は1つ（管理情報詳細を開くだけ）
        $this->post(route('articles.management.store', ['type' => 'posts', 'id' => $post->id]), $this->selected())->assertRedirect();
        $this->assertSame(1, ArticleManagement::count());
        $managementId = ArticleManagement::sole()->id;
        // 行があれば、記事の詳細の上のリンクは管理情報詳細
        $this->get(route('articles.show', ['type' => 'posts', 'id' => $post->id]))->assertOk()
            ->assertSee('<a href="' . route('managements.show', ['id' => $managementId]) . '">管理情報</a>', false)->assertDontSee('管理情報を作る');

        $this->put(route('managements.update', ['id' => $managementId]), $this->selected([
            '_form'              => 'management-edit',
            'article_type'       => 'acquisition',
            'article_subtype'    => 'know',
            'work_status'        => 'needs_revision',
            'main_search_intent' => '基本を知りたい',
            'sub_search_intents' => "例を見たい\n違いを知りたい",
            'main_keyword'       => 'PHP 入門',
            'sub_keywords'       => "PHP 基本\nPHP とは",
        ]))->assertSessionHasNoErrors();

        $management = ArticleManagement::sole();
        $this->assertSame(['例を見たい', '違いを知りたい'], $management->sub_search_intents);
        $this->assertSame(3, ArticleKeyword::count());

        // ブログ別の定義にない記事種類は受け付けない
        $this->put(route('managements.update', ['id' => $managementId]), $this->selected([
            'article_type' => 'unknown_type', 'work_status' => 'done',
        ]))->assertSessionHasErrors('article_type');

        // 変更した項目だけ履歴に残す
        $this->put(route('managements.update', ['id' => $managementId]), $this->selected([
            'article_type' => 'acquisition', 'article_subtype' => 'know', 'work_status' => 'in_progress',
            'main_search_intent' => '基本を知りたい', 'sub_search_intents' => "例を見たい\n違いを知りたい",
            'main_keyword' => 'PHP 入門', 'sub_keywords' => "PHP 基本\nPHP とは",
        ]))->assertSessionHasNoErrors();
        $lastChangeSet = ArticleManagementHistory::latest('id')->value('change_set_id');
        $this->assertSame(['work_status'], ArticleManagementHistory::where('change_set_id', $lastChangeSet)->pluck('field')->all());

        $this->post(route('articles.relations.store', ['type' => 'posts', 'id' => $post->id]), $this->selected([
            'related_type' => 'posts', 'related_id' => $other->id, 'relation_type' => 'next', 'sort_order' => 1,
        ]))->assertSessionHasNoErrors();
        $relation = ArticleRelation::sole();
        $this->assertTrue(ArticleManagementHistory::where('field', 'relations')->exists());

        // 「記事同士の関係」パネルは共通の一覧パネル（全○件・見出しの「関係」に ↑・右端に削除のボタン。D-193-01）。
        // 本文から post-101 へのリンクがあるため「あり」と表示する
        $html = $this->get(route('articles.show', ['type' => 'posts', 'id' => $post->id]))->assertOk()->getContent();
        preg_match('/<section class="panel list-panel" id="list-article-relations-panel">.*?<\/section>/s', $html, $panel);
        $this->assertNotEmpty($panel);
        $this->assertStringContainsString('<p class="list-count">全 1<span class="num-unit">件</span></p>', $panel[0]);
        $this->assertStringContainsString('関係<span class="list-sort-icon" aria-label="昇順">↑</span>', $panel[0]);
        $this->assertStringContainsString('<td data-label="本文からのリンク">あり</td>', $panel[0]);
        $this->assertStringContainsString('href="' . route('articles.show', ['type' => 'posts', 'id' => $other->id]) . '"', $panel[0]);
        $this->assertStringContainsString('action="' . route('articles.relations.destroy', ['type' => 'posts', 'id' => $post->id, 'relationId' => $relation->id]) . '"', $panel[0]);
        // 関係を追加する記事を探すフォームは、一覧の下（同じパネルの中）
        $this->assertStringContainsString('関係を追加する記事を探す', $panel[0]);
        // 「品質評価」「紹介している教材」パネルも共通の一覧パネル（D-193-01）
        $this->assertStringContainsString('id="list-article-evaluations-panel"', $html);
        $this->assertStringContainsString('id="list-article-materials-panel"', $html);
        $this->assertStringContainsString('人が確定した最新の評価', $html);

        $this->delete(route('articles.relations.destroy', ['type' => 'posts', 'id' => $post->id, 'relationId' => $relation->id]), $this->selected())
            ->assertSessionHasNoErrors();
        $this->assertSame(0, ArticleRelation::count());
    }

    public function test_delete_popup_requires_confirmation_and_wordpress_id(): void
    {
        $post = Post::where('wordpress_id', 101)->sole();
        // 作業中の編集案があっても、削除できる（D-125-02）
        $this->post(route('drafts.store'), $this->selected(['article_type' => 'posts', 'article_id' => $post->id, 'revision_scope' => 'minor']))
            ->assertRedirect();
        $draft = ArticleDraft::sole();

        // 記事の詳細：ページの上の表は「詳細」パネルの中。題名の行の右端のごみ箱のアイコンで、共通の削除のポップアップを開く（D-126-01）。
        // 題名は「投稿 #WordPress ID」、対象はカテゴリとタイトル（D-125-01）
        $html = $this->get(route('articles.show', ['type' => 'posts', 'id' => $post->id]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<section class="panel">\s*<h2 class="panel-title-row">\s*<span class="panel-title-text">詳細<\/span>\s*<span class="panel-title-icons">\s*<button type="button" class="btn-secondary panel-icon-button panel-icon-delete" data-modal-open="article-delete-modal" title="削除" aria-label="削除"><svg /u', $html);
        $this->assertMatchesRegularExpression('/<span class="panel-title-text">詳細<\/span>.*?<th>種類<\/th>.*?<th>ステータス<\/th>.*?<\/section>/su', $html);
        // 「編集」パネルの「削除」のボタンは、なくした
        $this->assertStringNotContainsString('data-modal-open="article-delete-modal">削除</button>', $html);
        $this->assertSame(1, substr_count($html, 'data-modal-open="article-delete-modal"'));
        $this->assertStringContainsString('id="article-delete-modal" class="blog-switch-modal site-modal" data-modal-mode="delete"', $html);
        $this->assertStringContainsString('<span class="modal-title-text">投稿 #101</span>', $html);
        $this->assertMatchesRegularExpression('/<th>カテゴリ<\/th>\s*<td>/u', $html);
        $this->assertMatchesRegularExpression('/<th>タイトル<\/th>\s*<td>\s*' . preg_quote(e($post->title_raw), '/') . '\s*<\/td>/u', $html);
        $this->assertStringContainsString('確認のため、ID（101）を入力してください', $html);
        $this->assertStringContainsString('data-expected="101"', $html);
        $this->assertStringContainsString("作業中の編集案（#{$draft->id}）は、削除すると自動で破棄になります。", $html);
        $this->assertStringContainsString('<span data-modal-submit-label>削除</span>', $html);
        $this->assertStringContainsString('data-button-icon="wordpress"', $html);
        // 確認の画面・前のリンク・ゴミ箱へ移動は、もうない
        $this->assertStringNotContainsString('完全に削除する</a>', $html);
        $this->assertStringNotContainsString('ゴミ箱へ移動する', $html);
        $this->get('/articles/posts/' . $post->id . '/delete')->assertStatus(405);
        $this->get('/articles/posts/' . $post->id . '/trash')->assertNotFound();

        $base = $post->wordpress_modified_gmt->format('Y-m-d H:i:s');
        $this->post(route('articles.delete', ['type' => 'posts', 'id' => $post->id]), $this->selected(['base_modified' => $base]))
            ->assertSessionHasErrors(['confirmed', 'confirm_id']);

        // ID が違うと、記事の詳細に戻り、エラーを出す
        $this->from(route('articles.show', ['type' => 'posts', 'id' => $post->id]))
            ->post(route('articles.delete', ['type' => 'posts', 'id' => $post->id]), $this->selected(['base_modified' => $base, 'confirmed' => 1, 'confirm_id' => '102']))
            ->assertRedirect(route('articles.show', ['type' => 'posts', 'id' => $post->id]))
            ->assertSessionHasErrors('confirm_id');
        $this->assertNull($post->fresh()->wordpress_deleted_at);

        // ID が合えば（前後の空白は無視）、完全に削除する。残った編集案は、自動で破棄になる
        $this->post(route('articles.delete', ['type' => 'posts', 'id' => $post->id]), $this->selected(['base_modified' => $base, 'confirmed' => 1, 'confirm_id' => ' 101 ']))
            ->assertRedirect();
        $this->assertNotNull($post->fresh()->wordpress_deleted_at);
        $this->assertSame(DraftState::Discarded, $draft->fresh()->state);

        // 削除した記事には、ごみ箱のアイコンを出さない（「詳細」パネルと、DB のアイコンは残す。D-159-03）
        $this->get(route('articles.show', ['type' => 'posts', 'id' => $post->id]))->assertOk()
            ->assertDontSee('data-modal-open="article-delete-modal"', false)
            ->assertDontSee('panel-icon-delete', false)
            ->assertSee('<span class="panel-title-text">詳細</span>', false)
            ->assertSee('<a href="' . route('database.blogos-db.show', ['table' => 'posts', 'id' => $post->id]) . '" class="btn-secondary panel-icon-button panel-icon-link" title="DB（投稿詳細）"', false);
    }

    public function test_updates_are_rejected_when_selected_blog_changed(): void
    {
        $post = Post::where('wordpress_id', 100)->sole();

        $this->post(route('drafts.store'), ['selected_blog_id' => 999, 'article_type' => 'posts', 'article_id' => $post->id])
            ->assertSessionHasErrors('selected_blog_id');
        $this->assertSame(0, ArticleDraft::count());
    }
}
