<?php

namespace Tests\Feature\Images;

use App\Enums\ImageKind;
use App\Enums\ImageStatus;
use App\Models\Blog;
use App\Models\Image;
use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 画面「画像」（D-174）：アップロードのポップアップ（新規のモード）・一覧パネルのアップロードのアイコン・条件パネルと検索条件・画面の名前
 */
class ImageListScreenTest extends TestCase
{
    use RefreshDatabase;

    protected Blog $blog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $this->actingAs(User::factory()->create());
        Image::create(['blog_id' => $this->blog->id, 'kind' => ImageKind::Diagram, 'status' => ImageStatus::Draft, 'title' => '図解の案']);
        Image::create(['blog_id' => $this->blog->id, 'kind' => ImageKind::Screenshot, 'status' => ImageStatus::Ready, 'title' => '確認済みの画面']);
    }

    public function test_upload_popup_opens_from_list_panel_icon(): void
    {
        $this->get(route('images.index'))->assertOk()
            ->assertSee('<h1>画像</h1>', false)
            ->assertDontSee('<h1>画像一覧</h1>', false)
            // 一覧パネルの題名の行のアップロードのアイコン（ツールチップ「アップロード」）
            ->assertSeeInOrder(['<span class="panel-title-text">一覧</span>', 'data-modal-open="image-upload-modal" data-modal-mode="create" title="アップロード"'], false)
            // 画像のポップアップ（新規のモード：題名の左の＋、「登録」「キャンセル」）
            ->assertSee('<div id="image-upload-modal" class="blog-switch-modal site-modal" data-modal-mode="create"', false)
            ->assertSee('<span class="modal-title-text">画像</span>', false)
            ->assertSee('<input type="hidden" name="_form" value="image-upload">', false)
            ->assertSee('<span data-modal-submit-label>登録</span>', false)
            ->assertSee('data-modal-close>キャンセル</button>', false)
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('data-resize="upload-note"', false)
            // 以前の画面の中の枠はない
            ->assertDontSee('<legend>画像をアップロードする</legend>', false);
    }

    public function test_upload_errors_reopen_the_popup(): void
    {
        $this->from(route('images.index'))->post(route('images.store'), [
            'selected_blog_id' => $this->blog->id, '_form' => 'image-upload', 'kind' => 'screenshot', 'title' => 'ファイルなし',
        ])->assertRedirect(route('images.index'));

        $html = $this->get(route('images.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#id="image-upload-modal"[^>]*data-modal-autoopen#', $html);
        // 入れた値はポップアップに残し、図の企画のポップアップには入れない（開きもしない）
        $this->assertStringContainsString('name="title" value="ファイルなし" required placeholder="例：Chrome', $html);
        $this->assertStringContainsString('name="title" value="" required placeholder="例：addEventListener', $html);
        $this->assertDoesNotMatchRegularExpression('#id="image-design-modal"[^>]*data-modal-autoopen#', $html);
    }

    /**
     * D-175：「AI で図を作る」の枠は、一覧パネルの「企画」のアイコンから開く、図の企画のポップアップ（共通の AI のポップアップ）。アイコンは「企画」→「アップロード」の順
     */
    public function test_design_popup_opens_from_planning_icon_before_upload_icon(): void
    {
        $this->get(route('images.index'))->assertOk()
            ->assertSeeInOrder([
                '<span class="panel-title-text">一覧</span>',
                'data-modal-open="image-design-modal" data-modal-mode="ai" title="企画"',
                'data-modal-open="image-upload-modal" data-modal-mode="create" title="アップロード"',
            ], false)
            ->assertSee('<div id="image-design-modal" class="blog-switch-modal site-modal" data-modal-mode="ai"', false)
            ->assertSee('<span class="modal-title-text">図の企画</span>', false)
            ->assertSee('action="' . route('images.design') . '"', false)
            ->assertSee('<input type="hidden" name="_form" value="image-design">', false)
            ->assertSee('<select name="format">', false)
            ->assertSee('name="target" value=""', false)
            ->assertSee('<legend>実行方式</legend>', false)
            // 以前の画面の中の枠はない
            ->assertDontSee('<legend>AI で図を作る</legend>', false);

        // ?target= で開いたときは、図を載せる記事を入れて、ポップアップを開いた状態にする
        $html = $this->get(route('images.index', ['target' => 'posts:12']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#id="image-design-modal"[^>]*data-modal-autoopen#', $html);
        $this->assertStringContainsString('name="target" value="posts:12"', $html);
    }

    public function test_design_errors_reopen_the_popup(): void
    {
        $this->from(route('images.index'))->post(route('images.design'), [
            'selected_blog_id' => $this->blog->id, '_form' => 'image-design', 'title' => '説明なし', 'format' => 'auto', 'execution_method' => 'manual',
        ])->assertRedirect(route('images.index'));

        $html = $this->get(route('images.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#id="image-design-modal"[^>]*data-modal-autoopen#', $html);
        $this->assertDoesNotMatchRegularExpression('#id="image-upload-modal"[^>]*data-modal-autoopen#', $html);
        $this->assertStringContainsString('name="title" value="説明なし" required placeholder="例：addEventListener', $html);
    }

    public function test_filters_are_in_condition_panel_and_shown_in_list_panel(): void
    {
        // 何も選ばないとき：条件パネルの欄は「（指定なし）」で、一覧パネルに検索条件を出さない（D-194-06）
        $this->get(route('images.index'))->assertOk()
            ->assertSee('<section class="panel list-filter-panel" id="images-filter">', false)
            ->assertSee('<select name="kind">', false)
            ->assertSee('<select name="status">', false)
            ->assertSee('<button type="submit" class="btn-secondary">検索</button>', false)
            ->assertSee('<option value="">（指定なし）</option>', false)
            ->assertDontSee('全て</option>', false)
            ->assertSeeInOrder(['<section class="panel list-panel" id="images-panel">', '<p class="list-count">全 2<span class="num-unit">件</span></p>'], false)
            ->assertDontSee('<p class="list-conditions-title">検索条件</p>', false)
            ->assertSee('図解の案')->assertSee('確認済みの画面')
            // 以前の種類・状態のリンクはない
            ->assertDontSee('種類：')
            ->assertDontSee(route('images.index', ['kind' => 'diagram']) . '"', false);

        // 種類と状態で絞り込む：条件パネルの欄を選んだ状態にし、検索条件に出す
        $this->get(route('images.index', ['kind' => 'screenshot', 'status' => 'ready']))->assertOk()
            ->assertSee('<option value="screenshot" selected>', false)
            ->assertSee('<option value="ready" selected>', false)
            ->assertSee('<tr><th>種類</th><td>' . ImageKind::Screenshot->label() . '</td></tr>', false)
            ->assertSee('<tr><th>状態</th><td>' . ImageStatus::Ready->label() . '</td></tr>', false)
            // 指定なしの出どころは出さない
            ->assertDontSee('<tr><th>出どころ</th>', false)
            ->assertSee('<p class="list-count">全 1<span class="num-unit">件</span></p>', false)
            ->assertSee('確認済みの画面')->assertDontSee('図解の案');
    }

    public function test_other_screens_link_with_new_name(): void
    {
        $image = Image::first();
        foreach ([route('images.show', ['id' => $image->id]), route('images.eyecatches')] as $url) {
            $this->get($url)->assertOk()->assertSee('<a href="' . route('images.index') . '">画像</a>', false);
        }
    }

    public function test_wordpress_only_media_are_listed_with_images(): void
    {
        // WordPress のメディアにだけある画像も、一覧に出す（D-191-01）。BlogOS の画像とつながっているメディア・画像でないメディア・WordPress で削除したメディアは出さない
        $only = Media::create(['blog_id' => $this->blog->id, 'wordpress_id' => 501, 'title_raw' => 'WordPressだけの画像', 'mime_type' => 'image/png', 'source_url' => 'https://blog.example.test/wp-content/uploads/only.png', 'sizes' => ['medium' => ['source_url' => 'https://blog.example.test/wp-content/uploads/only-300x200.png']], 'wordpress_date' => '2020-01-01 00:00:00']);
        $linked = Media::create(['blog_id' => $this->blog->id, 'wordpress_id' => 502, 'title_raw' => 'つながっているメディア', 'mime_type' => 'image/png', 'source_url' => 'https://blog.example.test/wp-content/uploads/linked.png']);
        Media::create(['blog_id' => $this->blog->id, 'wordpress_id' => 503, 'title_raw' => 'PDFのメディア', 'mime_type' => 'application/pdf', 'source_url' => 'https://blog.example.test/a.pdf']);
        Media::create(['blog_id' => $this->blog->id, 'wordpress_id' => 504, 'title_raw' => '削除したメディア', 'mime_type' => 'image/png', 'source_url' => 'https://blog.example.test/gone.png', 'wordpress_deleted_at' => now()]);
        Image::create(['blog_id' => $this->blog->id, 'kind' => ImageKind::Screenshot, 'status' => ImageStatus::Ready, 'title' => '登録済みの画面', 'media_id' => $linked->id]);

        $edit = route('terms.edit', ['type' => 'media', 'id' => $only->id]);
        $this->get(route('images.index'))->assertOk()
            ->assertSee('<select name="origin">', false)
            ->assertDontSee('<tr><th>出どころ</th>', false)
            ->assertSee('<p class="list-count">全 4<span class="num-unit">件</span></p>', false)
            // 新しい順：BlogOS の画像（今日作った）が先、2020年にアップロードしたメディアが後
            ->assertSeeInOrder(['登録済みの画面', '確認済みの画面', '図解の案', 'WordPressだけの画像'])
            ->assertSee('<a href="' . $edit . '">WordPressだけの画像</a>', false)
            ->assertSee('src="https://blog.example.test/wp-content/uploads/only-300x200.png"', false)
            ->assertSee('WordPress のメディア #501 / <span class="text-muted">WordPress にだけある</span>', false)
            ->assertDontSee('つながっているメディア')->assertDontSee('PDFのメディア')->assertDontSee('削除したメディア');

        // 出どころで絞り込む
        $this->get(route('images.index', ['origin' => 'wordpress']))->assertOk()
            ->assertSee('<option value="wordpress" selected>', false)
            ->assertSee('<tr><th>出どころ</th><td>WordPress にだけある</td></tr>', false)
            ->assertSee('<p class="list-count">全 1<span class="num-unit">件</span></p>', false)
            ->assertSee('WordPressだけの画像')->assertDontSee('確認済みの画面');
        $this->get(route('images.index', ['origin' => 'registered']))->assertOk()
            ->assertSee('<p class="list-count">全 1<span class="num-unit">件</span></p>', false)
            ->assertSee('登録済みの画面')->assertDontSee('WordPressだけの画像')->assertDontSee('図解の案');
        $this->get(route('images.index', ['origin' => 'blogos']))->assertOk()
            ->assertSee('<p class="list-count">全 2<span class="num-unit">件</span></p>', false)
            ->assertSee('図解の案')->assertSee('確認済みの画面')->assertDontSee('登録済みの画面')->assertDontSee('WordPressだけの画像');

        // 種類・状態で絞り込むと、メディアは出ない（種類・状態がないため）
        $this->get(route('images.index', ['status' => 'ready']))->assertOk()
            ->assertSee('<p class="list-count">全 2<span class="num-unit">件</span></p>', false)
            ->assertDontSee('WordPressだけの画像');

        // メディアの行から、メディアの詳細を開ける
        $this->get($edit)->assertOk()->assertSee('WordPressだけの画像');
    }
}
