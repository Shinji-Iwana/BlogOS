<?php

namespace Tests\Feature\Images;

use App\Enums\ImageKind;
use App\Enums\ImageStatus;
use App\Models\Blog;
use App\Models\Image;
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
        // 入れた値はポップアップに残し、AI で図を作る欄には入れない
        $this->assertStringContainsString('name="title" value="ファイルなし" required placeholder="例：Chrome', $html);
        $this->assertStringContainsString('name="title" value="" style="width:100%;" required placeholder="例：addEventListener', $html);
    }

    public function test_filters_are_in_condition_panel_and_shown_in_list_panel(): void
    {
        // 何も選ばないとき：検索条件は「全て」
        $this->get(route('images.index'))->assertOk()
            ->assertSee('<section class="panel list-filter-panel" id="images-filter">', false)
            ->assertSee('<select name="kind">', false)
            ->assertSee('<select name="status">', false)
            ->assertSee('<button type="submit" class="btn-secondary">検索</button>', false)
            ->assertSeeInOrder(['<section class="panel list-panel" id="images-panel">', '<p class="list-conditions-title">検索条件</p>', '<tr><th>種類</th><td>全て</td></tr>', '<tr><th>状態</th><td>全て</td></tr>', '<p class="list-count">全2件</p>'], false)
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
            ->assertSee('<p class="list-count">全1件</p>', false)
            ->assertSee('確認済みの画面')->assertDontSee('図解の案');
    }

    public function test_other_screens_link_with_new_name(): void
    {
        $image = Image::first();
        foreach ([route('images.show', ['id' => $image->id]), route('images.eyecatches'), route('images.legacy')] as $url) {
            $this->get($url)->assertOk()->assertSee('<a href="' . route('images.index') . '">画像</a>', false);
        }
    }
}
