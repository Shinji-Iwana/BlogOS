<?php

namespace Tests\Feature;

use App\Enums\DraftState;
use App\Models\ArticleDraft;
use App\Models\Blog;
use App\Models\Post;
use App\Models\User;
use App\Models\WordPressPushOperation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 投稿一覧・固定ページ一覧・編集案一覧・WordPress反映履歴一覧を、表示項目の設定（共通の一覧）に移した（D-153-15）
 */
class ArticleListsTest extends TestCase
{
    use RefreshDatabase;

    protected Blog $blog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
    }

    protected function article(int $wordpressId, string $title, ?string $date, array $attributes = []): Post
    {
        return Post::create([
            'blog_id' => $this->blog->id, 'wordpress_id' => $wordpressId, 'title_raw' => $title, 'status' => 'publish',
            'link' => "https://blog.example.test/{$wordpressId}.html", 'normalized_path' => "/{$wordpressId}.html", 'wordpress_date_gmt' => $date,
        ] + $attributes);
    }

    /**
     * 投稿一覧：WordPress側で完全に削除されたものは出さず、公開日の新しい順（見出しに ↓）。タイトルは記事の詳細へのリンク、作業中の編集案は編集案へのリンク
     */
    public function test_post_list(): void
    {
        $old = $this->article(1, '古い記事', '2026-01-01 00:00:00');
        $new = $this->article(2, '新しい記事', '2026-06-01 00:00:00');
        $this->article(3, '消えた記事', '2026-07-01 00:00:00', ['wordpress_deleted_at' => now()]);
        $draft = ArticleDraft::create(['uuid' => (string) Str::uuid(), 'blog_id' => $this->blog->id, 'post_id' => $new->id, 'target_type' => 'post', 'title_raw' => '新しい記事', 'state' => DraftState::Editing]);

        $response = $this->get(route('articles.index', ['type' => 'posts']))->assertOk();
        $list = $response->viewData('list');
        $this->assertSame([$new->id, $old->id], collect($list->rows()->items())->pluck('__id')->all());
        $this->assertSame(['base.wordpress_date_gmt', 'desc'], $list->sort());

        $html = $response->getContent();
        $this->assertStringContainsString('<a href="' . route('articles.show', ['type' => 'posts', 'id' => $new->id]) . '">新しい記事</a>', $html);
        $this->assertStringContainsString('<a href="' . route('drafts.edit', ['id' => $draft->id]) . '">#' . $draft->id . '</a>', $html);
        $this->assertStringContainsString('<td data-label="作業状態">未着手</td>', $html);
        $this->assertStringContainsString('<td data-label="ステータス">公開済み</td>', $html);
        $this->assertStringContainsString('WordPress側で完全に削除されたものは含みません。', $html);
        // 条件パネル：タイトル・ステータス・作業状態
        $this->assertSame(['タイトル', 'ステータス', '作業状態'], array_column($list->filterFields(), 'heading'));
        // 下に、投稿の履歴パネル（設定のポップアップは「投稿履歴表示項目」。D-184-01）
        $this->assertStringContainsString('投稿履歴表示項目', $html);

        // タイトルで検索
        $this->assertSame([$old->id], collect($this->get(route('articles.index', ['type' => 'posts', 'f' => ['base.title_raw' => '古い']]))->viewData('list')->rows()->items())->pluck('__id')->all());
    }

    /**
     * 編集案一覧：最初は状態が作業中・確認待ちだけ（状態の条件。条件パネルの状態の欄を選んだ状態にし、「検索条件」の表に「状態：作業中 / 確認待ち」。D-153-16）。
     * 上のリンク（searched=1）で、反映済み・破棄したものも出す
     */
    public function test_draft_list(): void
    {
        $make = fn (string $title, DraftState $state) => ArticleDraft::create(['uuid' => (string) Str::uuid(), 'blog_id' => $this->blog->id, 'target_type' => 'post', 'title_raw' => $title, 'state' => $state]);
        $editing = $make('作業中', DraftState::Editing);
        $pushed = $make('反映済み', DraftState::Pushed);

        $response = $this->get(route('drafts.index'))->assertOk();
        $list = $response->viewData('list');
        $this->assertSame([$editing->id], collect($list->rows()->items())->pluck('__id')->all());
        $this->assertSame(['状態' => '作業中 / 確認待ち'], $list->conditions());
        $response->assertSee('<input type="checkbox" name="f[base.state][]" value="editing" checked>', false)
            ->assertSee('<input type="checkbox" name="f[base.state][]" value="review" checked>', false)
            ->assertSee('<input type="checkbox" name="f[base.state][]" value="pushed" >', false)
            ->assertSee('<input type="hidden" name="searched" value="1">', false)
            ->assertSee('<a href="' . route('drafts.index', ['searched' => 1]) . '">反映済み・破棄したものも表示する</a>', false);

        // 反映済み・破棄したものも：状態の条件なし（検索条件の表は出さない）
        $all = $this->get(route('drafts.index', ['searched' => 1]))->assertOk();
        $this->assertEqualsCanonicalizing([$editing->id, $pushed->id], collect($all->viewData('list')->rows()->items())->pluck('__id')->all());
        $this->assertSame([], $all->viewData('list')->conditions());
        $all->assertSee('<a href="' . route('drafts.index') . '">作業中のものだけ表示する</a>', false);
        // 条件パネルで何も選ばずに検索しても、最初の条件には戻さない
        $this->assertSame([], $this->get(route('drafts.index', ['searched' => 1, 'f' => ['base.title_raw' => '']]))->viewData('list')->conditions());
        $this->assertStringContainsString('<td data-label="対象">新規の投稿</td>', $this->get(route('drafts.index'))->getContent());
    }

    /**
     * WordPress反映履歴一覧：新しい順（ID に ↓）。結果が確定していない記録の行は赤。履歴パネルはない
     */
    public function test_push_operation_list(): void
    {
        $make = fn (string $state) => WordPressPushOperation::create(['uuid' => (string) Str::uuid(), 'blog_id' => $this->blog->id, 'resource_type' => 'post', 'operation' => 'update', 'state' => $state]);
        $done = $make('completed');
        $unknown = $make('unknown');

        $response = $this->get(route('push-operations.index'))->assertOk();
        $list = $response->viewData('list');
        $this->assertSame([$unknown->id, $done->id], collect($list->rows()->items())->pluck('__id')->all());
        $this->assertSame(['base.id', 'desc'], $list->sort());
        $this->assertSame([$unknown->id => 'row-error'], $list->rowClasses());
        $this->assertNull($list->history());
        $this->assertStringContainsString('<a href="' . route('push-operations.show', ['id' => $done->id]) . '">' . $done->id . '</a>', $response->getContent());
    }
}
