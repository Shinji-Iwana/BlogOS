<?php

namespace Tests\Feature\Materials;

use App\Enums\MaterialKind;
use App\Enums\MaterialStatus;
use App\Models\Blog;
use App\Models\Category;
use App\Models\Material;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 教材一覧の上のリンク（教材を登録する。D-171-01）と、条件パネル・検索条件（D-171-02）。
 */
class MaterialListTest extends TestCase
{
    use RefreshDatabase;

    public function test_top_link_opens_create_with_book_selected(): void
    {
        Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $this->actingAs(User::factory()->create());

        $this->get(route('materials.index'))->assertOk()
            ->assertSee('<a href="' . route('materials.create') . '">教材を登録する</a>', false)
            ->assertDontSee('登録する：')
            ->assertDontSee(route('materials.create', ['kind' => 'udemy']), false);

        // 種類を指定しないときは、書籍を選んだ状態で開く
        $this->get(route('materials.create'))->assertOk()
            ->assertSee('<h1>教材を登録する</h1>', false)
            ->assertSee('name="kind" value="book" checked', false);
    }

    public function test_filters_are_in_the_condition_panel_and_shown_in_the_list_panel(): void
    {
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $this->actingAs(User::factory()->create());
        $js = Category::create(['blog_id' => $blog->id, 'wordpress_id' => 30, 'name' => 'JavaScript', 'slug' => 'js']);
        $book = Material::create(['blog_id' => $blog->id, 'kind' => MaterialKind::Book, 'status' => MaterialStatus::Active, 'name' => 'JavaScript入門']);
        $book->categories()->sync([$js->id]);
        Material::create(['blog_id' => $blog->id, 'kind' => MaterialKind::Udemy, 'status' => MaterialStatus::Active, 'name' => 'Python講座']);

        // 条件パネル（種類・カテゴリ・「検索」）。種類のリンクと、選ぶとすぐ送る欄はなくした
        $this->get(route('materials.index'))->assertOk()
            ->assertSeeInOrder(['<span class="panel-title-text">条件</span>', 'name="kind"', 'name="category"', '>検索</button>', '<span class="panel-title-text">一覧</span>'], false)
            ->assertDontSee('種類：')
            ->assertDontSee('onchange="this.form.submit()"', false)
            ->assertDontSee('絞り込みを外す')
            // 一覧パネル：全○件 → 表 → 全○件を表示とページ送り。指定なしなら検索条件は出さない（条件パネルの欄は「（指定なし）」。D-194-06）
            ->assertSee('<option value="">（指定なし）</option>', false)
            ->assertDontSee('<p class="list-conditions-title">検索条件</p>', false)
            ->assertSeeInOrder(['<p class="list-count">全 2<span class="num-unit">件</span></p>', '全 2<span class="num-unit">件</span> を表示', '<strong aria-current="page">1</strong>'], false);

        $this->get(route('materials.index', ['kind' => 'book', 'category' => $js->id]))->assertOk()
            ->assertSee('<option value="book" selected>', false)
            ->assertSee('<tr><th>種類</th><td>書籍</td></tr>', false)
            ->assertSee('<tr><th>カテゴリ</th><td>JavaScript（親カテゴリに登録した教材も出す）</td></tr>', false)
            ->assertSee('<p class="list-count">全 1<span class="num-unit">件</span></p>', false)
            ->assertSee('JavaScript入門</a>', false)
            ->assertDontSee('Python講座</a>', false);

        // 条件に合う教材がないときも、一覧パネルを出す
        $this->get(route('materials.index', ['kind' => 'school']))->assertOk()
            ->assertSee('<p class="list-count">全 0<span class="num-unit">件</span></p>', false)
            ->assertSee('<td colspan="11">ありません。</td>', false);
    }
}
