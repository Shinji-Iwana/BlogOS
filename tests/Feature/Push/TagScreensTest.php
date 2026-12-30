<?php

namespace Tests\Feature\Push;

use App\Enums\SyncTrigger;
use App\Models\Blog;
use App\Models\BlogCredential;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Services\Sync\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeWordPress;
use Tests\TestCase;

/**
 * タグ一覧・タグ詳細（D-161-01。カテゴリ一覧・カテゴリ詳細と同じ形。企画のアイコンはない）。
 */
class TagScreensTest extends TestCase
{
    use RefreshDatabase;

    protected Blog $blog;

    protected FakeWordPress $wp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        BlogCredential::create(['blog_id' => $this->blog->id, 'username' => 'admin', 'secret' => 'secret']);

        // タグ react（20）と vue（21）。記事 100 は react、101 は react と vue
        $this->wp = new FakeWordPress();
        $this->wp->settings['default_category'] = 1;
        $this->wp->lists['users'] = [FakeWordPress::user(1)];
        $this->wp->lists['categories'] = [FakeWordPress::term(1, ['name' => '未分類', 'slug' => 'uncategorized'])];
        $this->wp->lists['tags'] = [
            FakeWordPress::term(20, ['name' => 'React', 'slug' => 'react', 'taxonomy' => 'post_tag', 'description' => 'React の記事', 'link' => 'https://blog.example.test/tag/react/']),
            FakeWordPress::term(21, ['name' => 'Vue', 'slug' => 'vue', 'taxonomy' => 'post_tag', 'link' => 'https://blog.example.test/tag/vue/']),
        ];
        $this->wp->lists['posts'] = [
            FakeWordPress::post(100, ['categories' => [1], 'tags' => [20]]),
            FakeWordPress::post(101, ['categories' => [1], 'tags' => [20, 21]]),
        ];
        $this->wp->install();

        app(SyncService::class)->run($this->blog, SyncTrigger::Initial);
    }

    /**
     * タグ一覧：条件パネルと一覧パネル（ID・名前・スラッグ・記事）。右端は 新規 → DB → 設定（企画のアイコンはない）。ID から詳細を開く。下に履歴パネル
     */
    public function test_list_columns_icons_and_links(): void
    {
        $react = Tag::where('wordpress_id', 20)->sole();
        $html = $this->get(route('tags.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1>タグ</h1>', $html);
        preg_match('#<table class="data list-table"[^>]*>\s*<thead>(.*?)</thead>#s', $html, $head);
        preg_match_all('#<th[^>]*>(?:<a [^>]*>)?([^<]+)#u', $head[1], $headings);
        $this->assertSame(['ID', '名前', 'スラッグ', '記事'], array_map('trim', $headings[1]));
        $this->assertMatchesRegularExpression('#<td data-label="ID" class="cell-num"><a href="' . preg_quote(route('tags.show', ['id' => $react->id]), '#') . '">' . $react->id . '</a></td>\s*<td data-label="名前">React</td>\s*<td data-label="スラッグ">react</td>\s*<td data-label="記事" class="cell-num">2</td>#u', $html);
        $this->assertSeeInOrderHtml($html, ['React', 'Vue']);
        $this->assertMatchesRegularExpression('#<span class="panel-title-text">一覧</span>\s*<span class="panel-title-icons">\s*<button type="button" class="btn-secondary panel-icon-button" data-modal-open="tag-create-modal" data-modal-mode="create" title="新規".*?</button>\s*<a href="' . preg_quote(route('database.blogos-db.index', ['table' => 'tags']), '#') . '\?searched=1[^"]*" class="btn-secondary panel-icon-button panel-icon-link" title="DB（タグ一覧）".*?</a>\s*<button type="button" class="btn-secondary panel-icon-button" data-modal-open="list-tags-settings" data-modal-mode="edit" title="表示項目"#su', $html);
        $this->assertStringNotContainsString('data-modal-mode="ai"', $html);
        $this->assertStringContainsString('<span class="panel-title-text">条件</span>', $html);
        $this->assertStringContainsString('<span class="panel-title-text">履歴</span>', $html);

        // トップページの入口（カテゴリの次）
        $this->get(route('home'))->assertOk()->assertSeeInOrder(['カテゴリ', 'href="' . route('tags.index') . '"'], false);
        // 以前の詳細・更新・削除の URL（/terms/tags/…）は、もうない
        $this->get('/terms/tags/' . $react->id . '/edit')->assertNotFound();
        $this->put('/terms/tags/' . $react->id, ['selected_blog_id' => $this->blog->id])->assertNotFound();
        $this->delete('/terms/tags/' . $react->id, ['selected_blog_id' => $this->blog->id])->assertNotFound();
    }

    /**
     * 新規（＋）のポップアップから、承認して WordPress にタグを作り、そのタグの詳細へ移る
     */
    public function test_new_tag_from_list_panel(): void
    {
        $this->get(route('tags.index'))->assertOk()->assertSee('<div id="tag-create-modal" class="blog-switch-modal site-modal" data-modal-mode="create"', false);

        // 承認がないと作らない（ポップアップを開いたまま、中に誤りを出す）
        $this->from(route('tags.index'))->post(route('tags.store'), ['selected_blog_id' => $this->blog->id, '_form' => 'tag-create', 'values' => ['name' => 'Svelte', 'slug' => 'svelte']])
            ->assertRedirect(route('tags.index'))->assertSessionHasErrors('approved')->assertSessionHasInput('_form', 'tag-create');
        // 戻った画面：画面のデータに、戻したときの誤りと入力を足して描く（テストの続けての要求では、誤りが次の画面に届かないため。CategoryListTest と同じ）
        $data = $this->get(route('tags.index'))->assertOk()->original->getData();
        $session = app('session.store');
        $session->put('_old_input', ['_form' => 'tag-create', 'values' => ['name' => 'Svelte', 'slug' => 'svelte']]);
        request()->setLaravelSession($session);
        $errors = (new \Illuminate\Support\ViewErrorBag())->put('default', new \Illuminate\Support\MessageBag(['approved' => ['登録の内容を確認し、承認してください。']]));
        $html = view('tags.index', ['errors' => $errors] + $data)->render();
        $this->assertMatchesRegularExpression('#<div id="tag-create-modal" class="blog-switch-modal site-modal" data-modal-mode="create"\s+data-modal-autoopen\s*>#', $html);
        $this->assertGreaterThan(strpos($html, 'id="tag-create-modal"'), strpos($html, '<li>登録の内容を確認し、承認してください。</li>'));
        $this->assertStringContainsString('name="values[name]" value="Svelte"', $html);
        // 誤りは、画面の上には出さない（ポップアップの中だけ）
        $this->assertSame(1, substr_count($html, '登録の内容を確認し、承認してください。'));
        $this->assertNull(Tag::where('slug', 'svelte')->first());
        // 同じスラッグのタグがあれば作らない
        $this->post(route('tags.store'), ['selected_blog_id' => $this->blog->id, 'approved' => '1', 'values' => ['name' => 'React2', 'slug' => 'react']])
            ->assertSessionHasErrors('values.slug');

        $response = $this->post(route('tags.store'), ['selected_blog_id' => $this->blog->id, 'approved' => '1', 'values' => ['name' => 'Svelte', 'slug' => 'svelte', 'description' => 'Svelte の記事']])
            ->assertSessionHasNoErrors();
        $svelte = Tag::where('slug', 'svelte')->sole();
        $response->assertRedirect(route('tags.show', ['id' => $svelte->id]));
        $this->assertSame('Svelte の記事', collect($this->wp->lists['tags'])->firstWhere('slug', 'svelte')['description'] ?? null);
    }

    /**
     * タグ詳細：上のリンク「タグ一覧」、「詳細」パネル（編集 → 削除 → DB）、編集・削除のポップアップ、関連記事パネル（設定と DB のアイコン）
     */
    public function test_detail_panels_and_popups(): void
    {
        $react = Tag::where('wordpress_id', 20)->sole();
        $html = $this->get(route('tags.show', ['id' => $react->id]))->assertOk()->getContent();

        $this->assertStringContainsString('<h1>タグ：React</h1>', $html);
        $this->assertStringContainsString('<p><a href="' . route('tags.index') . '">タグ一覧</a></p>', $html);
        $this->assertStringNotContainsString('DBの値と変更履歴', $html);
        $this->assertMatchesRegularExpression('/<span class="panel-title-text">詳細<\/span>\s*<span class="panel-title-icons">\s*<button type="button" class="btn-secondary panel-icon-button" data-modal-open="term-edit-modal" title="編集".*?<button type="button" class="btn-secondary panel-icon-button panel-icon-delete" data-modal-open="term-delete-modal" title="削除".*?<\/button>\s*<a href="' . preg_quote(route('database.blogos-db.show', ['table' => 'tags', 'id' => $react->id]), '/') . '" class="btn-secondary panel-icon-button panel-icon-link" title="DB（タグ詳細）"/su', $html);
        $this->assertMatchesRegularExpression('/<th>名前<\/th>\s*<td\s*>React.*?<th>スラッグ<\/th>\s*<td\s*>react.*?<th>説明<\/th>\s*<td[^>]*>React の記事/su', $html);

        // 編集のポップアップ（送り先は /tags/{id}）。スラッグの警告は初めは隠す
        $this->assertStringContainsString('<div id="term-edit-modal" class="blog-switch-modal site-modal" data-modal-mode="edit" >', $html);
        $this->assertStringContainsString('action="' . route('tags.update', ['id' => $react->id]) . '"', $html);
        $this->assertStringContainsString('id="slug-warning" style="margin-bottom:12px; display:none;"', $html);
        // 削除のポップアップ：題名は「タグ #WordPress ID」、関連している投稿の数
        $this->assertStringContainsString('<span class="modal-title-text">タグ #20</span>', $html);
        $this->assertStringContainsString('関連している投稿：2件', $html);
        $this->assertStringContainsString('action="' . route('tags.destroy', ['id' => $react->id]) . '"', $html);

        // 関連記事：一覧パネルと同じ部品。検索条件は「タグ：React」、全 2<span class="num-unit">件</span>。右端は DB → 設定（D-160-03）
        $this->assertMatchesRegularExpression('#<span class="panel-title-text">関連記事</span>\s*<span class="panel-title-icons">\s*<a href="[^"]*" class="btn-secondary panel-icon-button panel-icon-link" title="DB（投稿一覧）".*?title="表示項目"#su', $html);
        $this->assertMatchesRegularExpression('#<span class="panel-title-text">関連記事</span>.*?<tr><th>タグ</th><td>React</td></tr>\s*</table>\s*<p class="list-count">全 2<span class="num-unit">件</span></p>#su', $html);
        $this->assertStringContainsString('<span class="modal-title-text">タグ詳細関連記事表示項目</span>', $html);
        $this->assertStringNotContainsString('<span class="panel-title-text">履歴</span>', $html);
        // DB のアイコンは、関連記事の投稿の ID の集まりで、BlogOS の DB の投稿の一覧を開く
        preg_match('#<a href="([^"]+)" class="btn-secondary panel-icon-button panel-icon-link" title="DB（投稿一覧）"#', $html, $db);
        $dbHtml = $this->get(html_entity_decode($db[1]))->assertOk()->getContent();
        $this->assertStringContainsString('全 2<span class="num-unit">件</span>', $dbHtml);
        $vue = Tag::where('wordpress_id', 21)->sole();
        $this->get(route('tags.show', ['id' => $vue->id]))->assertOk()->assertSee('<p class="list-count">全 1<span class="num-unit">件</span></p>', false);
    }

    /**
     * 更新：スラッグを変えるときは確認が要る。承認すると WordPress に反映し、反映記録へ移る。削除は WordPress ID を入れて確かめる
     */
    public function test_update_and_delete(): void
    {
        $vue = Tag::where('wordpress_id', 21)->sole();
        $base = ['name' => 'Vue', 'slug' => 'vue', 'description' => ''];

        // スラッグを変えるのに確認のチェックがない
        $this->from(route('tags.show', ['id' => $vue->id]))
            ->put(route('tags.update', ['id' => $vue->id]), ['selected_blog_id' => $this->blog->id, '_form' => 'term-edit', 'approved' => '1', 'base' => $base, 'values' => ['name' => 'Vue', 'slug' => 'vuejs', 'description' => '']])
            ->assertRedirect(route('tags.show', ['id' => $vue->id]))->assertSessionHasErrors('slug_change_confirmed')->assertSessionHasInput('_form', 'term-edit');
        $this->assertSame('vue', $vue->fresh()->slug);

        // 名前と説明だけなら、確認は要らない
        $this->put(route('tags.update', ['id' => $vue->id]), ['selected_blog_id' => $this->blog->id, 'approved' => '1', 'base' => $base, 'values' => ['name' => 'Vue.js', 'slug' => 'vue', 'description' => 'Vue の記事']])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Vue.js', $vue->fresh()->name);

        // 削除：ID が違うと画面に戻ってエラー。合えば消す
        $this->from(route('tags.show', ['id' => $vue->id]))
            ->delete(route('tags.destroy', ['id' => $vue->id]), ['selected_blog_id' => $this->blog->id, 'confirm_id' => '20', 'confirmed' => 1])
            ->assertRedirect(route('tags.show', ['id' => $vue->id]))->assertSessionHasErrors('confirm_id');
        $this->delete(route('tags.destroy', ['id' => $vue->id]), ['selected_blog_id' => $this->blog->id, 'confirm_id' => ' 21 ', 'confirmed' => 1])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNotNull($vue->fresh()->wordpress_deleted_at);

        // 削除した後は、詳細と DB のアイコンは出すが、編集・削除のアイコンは出さない。一覧からは消える
        $html = $this->get(route('tags.show', ['id' => $vue->id]))->assertOk()->getContent();
        $this->assertStringContainsString('WordPress側で既に削除されています。', $html);
        $this->assertStringContainsString('title="DB（タグ詳細）"', $html);
        $this->assertStringNotContainsString('data-modal-open="term-edit-modal"', $html);
        $this->assertStringNotContainsString('href="' . route('tags.show', ['id' => $vue->id]) . '"', $this->get(route('tags.index'))->getContent());

        // ほかのブログのタグは開けない
        $other = Blog::create(['home' => 'https://other.example.test', 'display_name' => 'Other']);
        $foreign = Tag::create(['blog_id' => $other->id, 'wordpress_id' => 99, 'name' => 'X', 'slug' => 'x']);
        $this->get(route('tags.show', ['id' => $foreign->id]))->assertNotFound();
        $this->assertSame(2, Post::count());
    }

    /**
     * @param  list<string>  $values
     */
    private function assertSeeInOrderHtml(string $html, array $values): void
    {
        $position = 0;
        foreach ($values as $value) {
            $found = strpos($html, '>' . $value . '<', $position);
            $this->assertNotFalse($found, $value);
            $position = $found;
        }
    }
}
