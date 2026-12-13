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

        // 本文から post-101 へのリンクがあるため「あり」と表示する
        $this->get(route('articles.show', ['type' => 'posts', 'id' => $post->id]))->assertSee('あり');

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
