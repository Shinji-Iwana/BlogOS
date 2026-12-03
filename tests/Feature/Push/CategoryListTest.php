<?php

namespace Tests\Feature\Push;

use App\Enums\SyncTrigger;
use App\Models\Blog;
use App\Models\BlogCredential;
use App\Models\Category;
use App\Models\User;
use App\Services\Push\TermPushService;
use App\Services\Sync\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeWordPress;
use Tests\TestCase;

/**
 * カテゴリの一覧と、スラッグを変えるときの確認（D-53）。
 */
class CategoryListTest extends TestCase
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

        // 親カテゴリ js（10）と子カテゴリ js-basic（11）。記事 100 は子、101 は親と子の両方
        $this->wp = new FakeWordPress();
        $this->wp->settings['default_category'] = 1;
        $this->wp->lists['users'] = [FakeWordPress::user(1)];
        $this->wp->lists['categories'] = [
            FakeWordPress::term(1, ['name' => '未分類', 'slug' => 'uncategorized']),
            FakeWordPress::term(10, ['name' => 'JavaScript', 'slug' => 'js', 'description' => 'JavaScript の基礎から応用まで']),
            FakeWordPress::term(11, ['name' => '基礎', 'slug' => 'js-basic', 'parent' => 10]),
        ];
        $this->wp->lists['posts'] = [
            FakeWordPress::post(100, ['categories' => [11], 'link' => 'https://blog.example.test/js/js-basic/100.html']),
            FakeWordPress::post(101, ['categories' => [10, 11], 'link' => 'https://blog.example.test/js/js-basic/101.html']),
        ];
        $this->wp->install();

        app(SyncService::class)->run($this->blog, SyncTrigger::Initial);
    }

    public function test_categories_are_listed_in_tree_order_with_post_counts(): void
    {
        $response = $this->get(route('categories.index'))->assertOk();

        $response->assertSeeInOrder(['JavaScript', 'js', '基礎', 'js-basic', '未分類']);
        $this->assertSame(1, app(\App\Services\Terms\CategoryTreeService::class)->tree($this->blog)->firstWhere('slug', 'js-basic')->depth);
    }

    /**
     * カテゴリ一覧の列は「名前」「スラッグ」「記事」。名前から詳細（/categories/{id}）を開き、スラッグは詳細と同じ形（読める形と URL）。
     * 上のリンクの「DBの値と変更履歴」と、表の上の説明はなくし、DB は「一覧」パネルの新規のアイコンの左のアイコンから開く（D-143）
     */
    public function test_list_columns_and_links(): void
    {
        $child = Category::where('wordpress_id', 11)->sole();
        $html = $this->get(route('categories.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<tr>\s*<th>名前</th>\s*<th>スラッグ</th>\s*<th>記事</th>\s*</tr>#u', $html);
        $this->assertStringNotContainsString('<th>説明</th>', $html);
        $this->assertStringNotContainsString('JavaScript の基礎から応用まで', $html);
        $this->assertStringNotContainsString('>編集</a>', $html);
        // 名前は詳細へ（WordPress のページではない）
        $this->assertStringContainsString('<a href="' . route('categories.show', ['id' => $child->id]) . '">基礎</a>', $html);
        // スラッグの下に、カテゴリのページの URL（別のタブで開くリンク）
        $this->assertMatchesRegularExpression('#<td>js-basic<br><a href="[^"]+" target="_blank"#u', $html);
        // 上のリンクと説明
        $this->assertStringNotContainsString('DBの値と変更履歴', $html);
        $this->assertStringNotContainsString('名前・説明・スラッグ・親カテゴリは「編集」から変え', $html);
        // 「一覧」パネルの右端：DB（BlogOS の DB のカテゴリの一覧）が、新規の左
        $this->assertMatchesRegularExpression('#<span class="panel-title-text">一覧</span>\s*<span class="panel-title-icons">\s*<a href="' . preg_quote(route('database.blogos-db.index', ['table' => 'categories']), '#') . '" class="btn-secondary panel-icon-button panel-icon-link" title="DB（カテゴリ一覧）".*?</a>\s*<button type="button" class="btn-secondary panel-icon-button" data-modal-open="category-create-modal" data-modal-mode="create" title="新規"#su', $html);

        // 以前の詳細の URL（/terms/categories/{id}/edit）は、もうない
        $this->get('/terms/categories/' . $child->id . '/edit')->assertNotFound();
        // 更新・削除も /categories/{id} へ切り分けた（以前の /terms/categories/{id} は、もうない。D-144-02）
        $this->assertSame(url('/categories/' . $child->id), route('categories.update', ['id' => $child->id]));
        $this->assertSame(url('/categories/' . $child->id), route('categories.destroy', ['id' => $child->id]));
        $this->put('/terms/categories/' . $child->id, ['selected_blog_id' => $this->blog->id])->assertNotFound();
        $this->delete('/terms/categories/' . $child->id, ['selected_blog_id' => $this->blog->id])->assertNotFound();
    }

    public function test_edit_warns_how_many_post_urls_change_with_the_slug(): void
    {
        $parent = Category::where('wordpress_id', 10)->sole();

        // 親カテゴリのスラッグは、子カテゴリの記事の URL にも入る（記事 100・101 の2件。重複は1件）
        $this->get(route('categories.show', ['id' => $parent->id]))->assertOk()
            ->assertSee('スラッグを変えると、URL が変わります。')
            ->assertSee('<strong>2件</strong>', false)
            ->assertSee('https://blog.example.test/js/js-basic/100.html');
    }

    /**
     * 「詳細」パネルと、編集・削除のポップアップ（D-128。確認画面 mock-term-modal）
     */
    public function test_detail_panel_and_popups(): void
    {
        $child = Category::where('wordpress_id', 11)->sole();
        $html = $this->get(route('categories.show', ['id' => $child->id]))->assertOk()->getContent();

        // 上のリンクは「カテゴリ一覧へ」だけ（「DBの値と変更履歴」はなくし、「詳細」パネルの DB のアイコンにした。D-143-02・D-143-03）
        $this->assertStringContainsString('<p><a href="' . route('categories.index') . '">カテゴリ一覧へ</a></p>', $html);
        $this->assertStringNotContainsString('DBの値と変更履歴', $html);
        $this->assertStringNotContainsString('カテゴリの一覧に戻る', $html);
        // 「詳細」パネル：右端に DB（BlogOS の DB のカテゴリの詳細。ツールチップ「DB（カテゴリ詳細）」。D-144-01）、鉛筆（編集）、ごみ箱（削除）の順。表は親カテゴリ（親 -> 子の形）・名前・スラッグ（URL のリンク）・説明
        $this->assertMatchesRegularExpression('/<span class="panel-title-text">詳細<\/span>\s*<span class="panel-title-icons">\s*<a href="' . preg_quote(route('database.blogos-db.show', ['table' => 'categories', 'id' => $child->id]), '/') . '" class="btn-secondary panel-icon-button panel-icon-link" title="DB（カテゴリ詳細）".*?<\/a>\s*<button type="button" class="btn-secondary panel-icon-button" data-modal-open="term-edit-modal" title="編集".*?<button type="button" class="btn-secondary panel-icon-button panel-icon-delete" data-modal-open="term-delete-modal" title="削除"/su', $html);
        $this->assertMatchesRegularExpression('/<th>親カテゴリ<\/th>\s*<td\s*>JavaScript.*?<th>名前<\/th>\s*<td\s*>基礎.*?<th>スラッグ<\/th>\s*<td\s*>js-basic.*?<th>説明<\/th>/su', $html);
        // 前のパネル（入力欄の「情報を更新する」・「完全に削除する」）は、もうない
        $this->assertStringNotContainsString('<h2>情報を更新する</h2>', $html);
        $this->assertStringNotContainsString('<h2>完全に削除する</h2>', $html);

        // 編集のポップアップ：編集のモード、「更新」（WordPress のアイコン）。スラッグの警告は初めは隠す。送るときのブラウザの確認はない
        $this->assertStringContainsString('<div id="term-edit-modal" class="blog-switch-modal site-modal" data-modal-mode="edit" >', $html);
        $this->assertMatchesRegularExpression('/<div id="term-edit-modal".*?<span data-modal-submit-label>更新<\/span>/su', $html);
        $this->assertStringContainsString('id="slug-warning" style="margin-bottom:12px; display:none;"', $html);
        $this->assertStringContainsString("modal.dataset.modalMode === 'edit'", $html);
        $this->assertStringContainsString('submit.disabled = ! approved.checked || (changed && ! slugCheck.checked);', $html);
        $this->assertStringNotContainsString('本当に変更して、WordPress へ反映しますか', $html);
        $this->assertStringNotContainsString('にチェックを入れてください。\');', $html);

        // 削除のポップアップ：共通の削除のポップアップ。題名は「カテゴリ #WordPress ID」、表は親カテゴリ・名前・スラッグ
        $this->assertStringContainsString('id="term-delete-modal" class="blog-switch-modal site-modal" data-modal-mode="delete"', $html);
        $this->assertStringContainsString('<span class="modal-title-text">カテゴリ #11</span>', $html);
        $this->assertMatchesRegularExpression('/<table class="data delete-modal-target">\s*<tr>\s*<th>親カテゴリ<\/th>\s*<td>\s*JavaScript\s*<\/td>.*?<th>名前<\/th>\s*<td>\s*基礎\s*<\/td>.*?<th>スラッグ<\/th>\s*<td>\s*js-basic\s*<\/td>\s*<\/tr>\s*<\/table>/su', $html);
        $this->assertStringContainsString('data-expected="11"', $html);
        $this->assertStringContainsString('<input type="hidden" name="_method" value="DELETE">', $html);

        // 削除：ID が違うと、画面に戻ってエラーを出す。合えば（前後の空白は無視）消す
        $this->from(route('categories.show', ['id' => $child->id]))
            ->delete(route('categories.destroy', ['id' => $child->id]), ['selected_blog_id' => $this->blog->id, 'confirm_id' => '10', 'confirmed' => 1])
            ->assertRedirect(route('categories.show', ['id' => $child->id]))->assertSessionHasErrors('confirm_id');
        $this->assertNull($child->fresh()->wordpress_deleted_at);
        $this->delete(route('categories.destroy', ['id' => $child->id]), ['selected_blog_id' => $this->blog->id, 'confirm_id' => ' 11 ', 'confirmed' => 1])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNotNull($child->fresh()->wordpress_deleted_at);

        // 削除した後は、詳細と DB のアイコンは出すが、編集・削除のアイコンとポップアップは出さない
        $html = $this->get(route('categories.show', ['id' => $child->id]))->assertOk()->getContent();
        $this->assertStringContainsString('<span class="panel-title-text">詳細</span>', $html);
        $this->assertStringContainsString('title="DB（カテゴリ詳細）"', $html);
        $this->assertStringNotContainsString('data-modal-open="term-edit-modal"', $html);
        $this->assertStringNotContainsString('data-modal-open="term-delete-modal"', $html);
        $this->assertStringNotContainsString('id="term-edit-modal"', $html);
    }

    /**
     * 編集のポップアップの入力の誤りで戻ったとき（D-128-03）
     */
    public function test_edit_popup_stays_open_on_error(): void
    {
        $child = Category::where('wordpress_id', 11)->sole();

        // 入力の誤りで戻ったときは、編集のポップアップを開いたままにして、中に誤りを出す（ブログの登録と同じ形。D-128-03）
        $base = app(TermPushService::class)->currentValues($child);
        $this->from(route('categories.show', ['id' => $child->id]))
            ->put(route('categories.update', ['id' => $child->id]), [
                'selected_blog_id' => $this->blog->id, '_form' => 'term-edit', 'base' => $base, 'values' => ['name' => '基礎2'] + $base,
            ])->assertRedirect(route('categories.show', ['id' => $child->id]))->assertSessionHasErrors('approved')
            ->assertSessionHasInput('_form', 'term-edit');
        // スラッグを変えて、スラッグの確認のチェックがないとき（コントローラーが誤りを返す）。戻った画面で、ポップアップを開いたままにする
        $this->from(route('categories.show', ['id' => $child->id]))
            ->put(route('categories.update', ['id' => $child->id]), [
                'selected_blog_id' => $this->blog->id, '_form' => 'term-edit', 'base' => $base, 'approved' => '1', 'values' => ['slug' => 'js-basic2'] + $base,
            ])->assertRedirect(route('categories.show', ['id' => $child->id]))->assertSessionHasErrors('slug_change_confirmed');
        // 戻った画面：画面のデータに、戻したときの誤りと入力（_form を含む）を足して描く
        // （テストの続けての要求では、戻したときの誤りが次の画面に届かないため、画面だけを描いて確かめる）
        $data = $this->get(route('categories.show', ['id' => $child->id]))->assertOk()->original->getData();
        $session = app('session.store');
        $session->put('_old_input', ['_form' => 'term-edit', 'base' => $base, 'approved' => '1', 'values' => ['slug' => 'js-basic2'] + $base]);
        request()->setLaravelSession($session);
        $errors = (new \Illuminate\Support\ViewErrorBag())->put('default', new \Illuminate\Support\MessageBag(['slug_change_confirmed' => ['スラッグを変えると URL が変わります。影響を確認し、「URL が変わることを理解したうえで変更します」にチェックを入れてください。']]));
        $html = view('categories.show', ['errors' => $errors] + $data)->render();
        $this->assertMatchesRegularExpression('/id="term-edit-modal" class="[^"]*" data-modal-mode="edit"\s+data-modal-autoopen/', $html);
        $this->assertMatchesRegularExpression('/<ul class="text-error">\s*<li>スラッグを変えると URL が変わります。/u', $html);
        $this->assertStringContainsString('name="values[slug]" value="js-basic2"', $html);
        // 誤りは、画面の上には出さない（ポップアップの中だけ）
        $this->assertSame(1, substr_count($html, 'スラッグを変えると URL が変わります。影響を確認し'));
    }

    public function test_slug_change_requires_confirmation(): void
    {
        $parent = Category::where('wordpress_id', 10)->sole();
        $base = app(TermPushService::class)->currentValues($parent);
        $form = ['selected_blog_id' => $this->blog->id, 'base' => $base, 'approved' => '1'];

        // 確認のチェックがなければ、反映しない
        $this->put(route('categories.update', ['id' => $parent->id]), $form + ['values' => ['slug' => 'javascript'] + $base])
            ->assertSessionHasErrors('slug_change_confirmed');
        $this->assertSame('js', $this->wp->lists['categories'][1]['slug']);

        // 確認のチェックがあれば、反映する
        $this->put(route('categories.update', ['id' => $parent->id]), $form + ['values' => ['slug' => 'javascript'] + $base, 'slug_change_confirmed' => '1'])
            ->assertRedirect();
        $this->assertSame('javascript', $this->wp->lists['categories'][1]['slug']);
    }

    public function test_other_changes_do_not_need_slug_confirmation(): void
    {
        $parent = Category::where('wordpress_id', 10)->sole();
        $base = app(TermPushService::class)->currentValues($parent);

        $this->put(route('categories.update', ['id' => $parent->id]), [
            'selected_blog_id' => $this->blog->id, 'base' => $base, 'approved' => '1', 'values' => ['description' => '新しい説明'] + $base,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('新しい説明', $this->wp->lists['categories'][1]['description']);
    }

    /**
     * 親カテゴリの選択肢は、カテゴリの一覧と同じ親子の順（子は字下げと「└」）。編集では、自分と自分の子は選べない（D-141-01）
     */
    public function test_parent_options_are_in_tree_order(): void
    {
        $parent = Category::where('wordpress_id', 10)->sole();
        $child = Category::where('wordpress_id', 11)->sole();

        // 新規のポップアップ：全てのカテゴリを、親 → 子の順に
        $this->get(route('categories.index'))->assertOk()
            ->assertSeeInOrder(['<option value="0">（なし）</option>', '<option value="10" >JavaScript</option>', '<option value="11" >　└ 基礎</option>', '<option value="1" >未分類</option>'], false);

        // 親カテゴリの編集：自分（10）と、子（11）は選べない
        $html = $this->get(route('categories.show', ['id' => $parent->id]))->assertOk()->getContent();
        preg_match('#<select name="values\[parent\]">(.*?)</select>#s', $html, $select);
        $this->assertStringContainsString('<option value="1" >未分類</option>', $select[1]);
        $this->assertStringNotContainsString('<option value="10"', $select[1]);
        $this->assertStringNotContainsString('<option value="11"', $select[1]);
        // 子カテゴリの編集：今の親（10）を選んでいる
        $this->get(route('categories.show', ['id' => $child->id]))->assertOk()
            ->assertSee('<option value="10" selected>JavaScript</option>', false);
    }

    /**
     * カテゴリ一覧の表は「一覧」のパネルに入れ、題名の行の右端の新規（＋）のアイコンで、カテゴリのポップアップを新規のモードで開く。
     * 承認して登録すると、WordPress にカテゴリを作り、そのカテゴリの画面へ移る（D-141-02）
     */
    public function test_new_category_from_list_panel(): void
    {
        $this->get(route('categories.index'))->assertOk()
            ->assertSeeInOrder(['<section class="panel">', '<span class="panel-title-text">一覧</span>', 'title="DB（カテゴリ一覧）"', 'data-modal-open="category-create-modal" data-modal-mode="create" title="新規"', '<th>名前</th>'], false)
            ->assertSee('<div id="category-create-modal" class="blog-switch-modal site-modal" data-modal-mode="create"', false);

        // 承認がないと作らない（ポップアップを開いたまま）
        $this->post(route('categories.store'), ['selected_blog_id' => $this->blog->id, '_form' => 'category-create', 'values' => ['name' => 'DOM', 'slug' => 'js-dom', 'parent' => 10]])
            ->assertSessionHasErrors('approved');
        $this->assertNull(Category::where('slug', 'js-dom')->first());
        // 同じスラッグのカテゴリがあれば作らない
        $this->post(route('categories.store'), ['selected_blog_id' => $this->blog->id, 'approved' => '1', 'values' => ['name' => 'JS', 'slug' => 'js']])
            ->assertSessionHasErrors('values.slug');

        $response = $this->post(route('categories.store'), ['selected_blog_id' => $this->blog->id, 'approved' => '1', 'values' => ['name' => 'DOM', 'slug' => 'js-dom', 'parent' => 10, 'description' => 'DOM の操作']])
            ->assertSessionHasNoErrors();
        $dom = Category::where('slug', 'js-dom')->sole();
        $response->assertRedirect(route('categories.show', ['id' => $dom->id]));
        $this->assertSame(Category::where('wordpress_id', 10)->value('id'), $dom->parent_id);
        $this->assertSame('DOM の操作', collect($this->wp->lists['categories'])->firstWhere('slug', 'js-dom')['description'] ?? null);
    }

    /**
     * 子カテゴリ案の「登録」（D-152-01・D-152-02）：カテゴリ一覧の＋と同じポップアップを、案の親カテゴリ・名前・スラッグ・範囲（説明）を入れて開き、
     * WordPress にカテゴリを作って、案を「採用」にする。「見送り」はそのまま
     */
    public function test_register_category_from_suggestion(): void
    {
        $javascript = Category::where('wordpress_id', 10)->sole();
        $make = fn (array $values) => \App\Models\TopicSuggestion::create($values + ['blog_id' => $this->blog->id, 'type' => 'category', 'category_id' => $javascript->id, 'status' => \App\Enums\SuggestionStatus::Pending]);
        $suggestion = $make(['title' => '配列・コレクション', 'slug' => 'js-array', 'scope' => '配列と "Map"・<Set> を扱います。']);

        $html = $this->get(route('categories.suggestions.index'))->assertOk()->getContent();
        // 「採用」は「登録」に変えた。ポップアップを開くだけのため、ボタンのアイコンは付けない（D-121-01）。値は JSON で渡す（範囲は説明の欄へ）
        $prefill = htmlspecialchars(json_encode(['parent' => 10, 'name' => '配列・コレクション', 'slug' => 'js-array', 'description' => '配列と "Map"・<Set> を扱います。', 'suggestion' => $suggestion->id], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES);
        $this->assertStringContainsString('<button type="button" data-modal-open="category-create-modal" data-modal-mode="create" data-category-prefill="' . $prefill . '">登録</button>', $html);
        $this->assertStringNotContainsString('value="accept"', $html);
        $this->assertMatchesRegularExpression('#<input type="hidden" name="action" value="reject">\s*<button type="submit" class="btn-secondary"><span class="button-icon" data-button-icon="blogos"#u', $html);
        // ポップアップは、カテゴリ一覧と同じ部品（新規のモード。案の ID の欄がある）
        $this->assertStringContainsString('<div id="category-create-modal" class="blog-switch-modal site-modal" data-modal-mode="create"', $html);
        $this->assertStringContainsString('<input type="hidden" name="suggestion_id" value="">', $html);
        $this->assertStringContainsString('<option value="10" >JavaScript</option>', $html);
        $this->assertStringContainsString("document.querySelectorAll('[data-category-prefill]')", $html);

        // 登録：WordPress に作り（説明は案の範囲）、案を採用にして、子カテゴリ案の画面に戻る
        $this->from(route('categories.suggestions.index'))->post(route('categories.store'), [
            'selected_blog_id' => $this->blog->id, '_form' => 'category-create', 'approved' => '1', 'suggestion_id' => $suggestion->id,
            'values' => ['name' => '配列・コレクション', 'slug' => 'js-array', 'parent' => 10, 'description' => '配列と "Map"・<Set> を扱います。'],
        ])->assertSessionHasNoErrors()->assertRedirect(route('categories.suggestions.index'))
            ->assertSessionHas('status', 'カテゴリ「配列・コレクション」を WordPress に作り、子カテゴリの案「配列・コレクション」を採用にしました。');
        $array = Category::where('slug', 'js-array')->sole();
        $this->assertSame($javascript->id, $array->parent_id);
        $this->assertSame('配列と "Map"・<Set> を扱います。', collect($this->wp->lists['categories'])->firstWhere('slug', 'js-array')['description'] ?? null);
        $this->assertSame(\App\Enums\SuggestionStatus::Accepted, $suggestion->fresh()->status);
        $this->assertNotNull($suggestion->fresh()->reviewed_at);

        // 確認待ちでない案（採用にした後など）では作らない。ポップアップを開いたまま、中に誤りを出す（案の ID は残す）
        $this->from(route('categories.suggestions.index'))->post(route('categories.store'), [
            'selected_blog_id' => $this->blog->id, '_form' => 'category-create', 'approved' => '1', 'suggestion_id' => $suggestion->id,
            'values' => ['name' => 'もう一度', 'slug' => 'js-again', 'parent' => 10],
        ])->assertRedirect(route('categories.suggestions.index'))->assertSessionHasErrors('suggestion_id');
        $this->assertNull(Category::where('slug', 'js-again')->first());
        // 戻った画面（このテストの続けての要求では、戻したときの誤りが次の画面に届かないため、画面だけを描いて確かめる。上の編集のテストと同じ）
        $data = $this->get(route('categories.suggestions.index'))->assertOk()->original->getData();
        $session = app('session.store');
        $session->put('_old_input', ['_form' => 'category-create', 'approved' => '1', 'suggestion_id' => (string) $suggestion->id, 'values' => ['name' => 'もう一度', 'slug' => 'js-again', 'parent' => '10']]);
        request()->setLaravelSession($session);
        $errors = (new \Illuminate\Support\ViewErrorBag())->put('default', new \Illuminate\Support\MessageBag(['suggestion_id' => ['この子カテゴリの案は、もう確認待ちではありません。画面を開き直してください。']]));
        $html = view('categories.suggestions.index', ['errors' => $errors] + $data)->render();
        $this->assertMatchesRegularExpression('#id="category-create-modal"[^>]*data-modal-autoopen#', $html);
        $this->assertStringContainsString('この子カテゴリの案は、もう確認待ちではありません。', $html);
        $this->assertStringContainsString('<input type="hidden" name="suggestion_id" value="' . $suggestion->id . '">', $html);

        // ＋から登録したとき（案の ID なし）は、今までどおりカテゴリの詳細へ
        $this->post(route('categories.store'), ['selected_blog_id' => $this->blog->id, 'approved' => '1', 'values' => ['name' => 'DOM', 'slug' => 'js-dom', 'parent' => 10]])
            ->assertRedirect(route('categories.show', ['id' => Category::where('slug', 'js-dom')->value('id') ?? 0]));
    }

    /**
     * カテゴリ一覧の「条件」パネル：親カテゴリで絞り込むと、そのカテゴリと子・孫だけを出し、一覧のパネルの一番上に「絞り込み条件」の表を出す（D-145-01）
     */
    public function test_filter_by_parent_category(): void
    {
        $javascript = Category::where('wordpress_id', 10)->sole();
        $basic = Category::where('wordpress_id', 11)->sole();

        // 初めて開いたとき：指定なし。全てのカテゴリを出し、「絞り込み条件」は出さない
        $html = $this->get(route('categories.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<span class="panel-title-text">条件</span>.*?<select name="parent">\s*<option value="">（指定なし）</option>#su', $html);
        // 選択肢は、子カテゴリを持つカテゴリだけ
        preg_match('#<select name="parent">(.*?)</select>#s', $html, $select);
        $this->assertStringContainsString('<option value="' . $javascript->id . '" >JavaScript</option>', $select[1]);
        $this->assertStringNotContainsString('基礎', $select[1]);
        $this->assertStringNotContainsString('未分類', $select[1]);
        $this->assertStringNotContainsString('絞り込み条件', $html);
        $this->assertStringContainsString('表示件数：3件', $html);
        // 「条件」パネルは「一覧」パネルの上
        $this->assertLessThan(strpos($html, '<span class="panel-title-text">一覧</span>'), strpos($html, '<span class="panel-title-text">条件</span>'));

        // 親カテゴリを指定：そのカテゴリと子だけ。一覧のパネルの一番上に「絞り込み条件」と、項目名と値の表
        $html = $this->get(route('categories.index', ['parent' => $javascript->id]))->assertOk()->getContent();
        $this->assertStringContainsString('<option value="' . $javascript->id . '" selected>JavaScript</option>', $html);
        $this->assertMatchesRegularExpression('#<span class="panel-title-text">一覧</span>.*?</h2>\s*<p>絞り込み条件</p>\s*<table class="data detail-table filter-conditions">\s*<tr><th>親カテゴリ</th><td>JavaScript</td><td class="filter-clear"><form method="GET" action="' . preg_quote(route('categories.index'), '#') . '"><button type="submit" class="btn-secondary">解除</button></form></td></tr>\s*</table>\s*<p>表示件数：2件#su', $html);
        $this->assertStringContainsString('<a href="' . route('categories.show', ['id' => $basic->id]) . '">基礎</a>', $html);
        $this->assertStringNotContainsString('>未分類</a>', $html);
        // DB のアイコンは、BlogOS の DB のカテゴリの一覧も同じカテゴリと子・孫に絞って開く（D-146-01）
        $this->assertStringContainsString('<a href="' . e(route('database.blogos-db.index', ['table' => 'categories', 'branch' => $javascript->id])) . '" class="btn-secondary panel-icon-button panel-icon-link" title="DB（カテゴリ一覧）"', $html);
        $this->assertEqualsCanonicalizing([$javascript->id, $basic->id], collect($this->get(route('database.blogos-db.index', ['table' => 'categories', 'branch' => $javascript->id]))->assertOk()->viewData('records')->items())->pluck('id')->all());

        // 子カテゴリを持たないカテゴリ・ない ID は、指定なしと同じ
        $this->get(route('categories.index', ['parent' => $basic->id]))->assertOk()->assertDontSee('絞り込み条件')->assertSee('表示件数：3件');
    }

    /**
     * カテゴリ詳細の「関連記事」パネル：このカテゴリが付いた投稿（タイトル・ステータス・記事種類。一覧の共通ルール。D-145-02）
     */
    public function test_related_posts_panel(): void
    {
        $basic = Category::where('wordpress_id', 11)->sole();
        $post = \App\Models\Post::where('wordpress_id', 101)->sole();
        \App\Models\ArticleManagement::create(['blog_id' => $this->blog->id, 'post_id' => $post->id, 'article_type' => 'acquisition']);

        $html = $this->get(route('categories.show', ['id' => $basic->id]))->assertOk()->getContent();
        // 「詳細」パネルの下に「関連記事」パネル。表示件数の行・列の見出し
        $this->assertLessThan(strpos($html, '<span class="panel-title-text">関連記事</span>'), strpos($html, '<span class="panel-title-text">詳細</span>'));
        $this->assertMatchesRegularExpression('#<span class="panel-title-text">関連記事</span>\s*</h2>\s*<p>表示件数：2件（公開日の新しい順）</p>.*?<tr>\s*<th>タイトル</th>\s*<th class="cell-nowrap">ステータス</th>\s*<th class="cell-nowrap">記事種類</th>\s*</tr>#su', $html);
        // タイトルは投稿一覧と同じく記事の詳細へ。ステータスと記事種類は日本語で、折り返さない（D-148-01）
        $this->assertMatchesRegularExpression('#<td><a href="' . preg_quote(route('articles.show', ['type' => 'posts', 'id' => $post->id]), '#') . '">Title 101</a></td>\s*<td class="cell-nowrap">公開済み</td>\s*<td class="cell-nowrap">集客記事</td>#u', $html);
        $this->assertStringContainsString('<span class="text-muted">（未設定）</span>', $html);

        // 親カテゴリ（JavaScript）には、直接付いた投稿（101）だけ。カテゴリ一覧の「記事」の数と同じ
        $javascript = Category::where('wordpress_id', 10)->sole();
        $this->get(route('categories.show', ['id' => $javascript->id]))->assertOk()->assertSee('表示件数：1件（公開日の新しい順）');
        // 投稿のないカテゴリ
        $this->get(route('categories.show', ['id' => Category::where('wordpress_id', 1)->value('id')]))->assertOk()->assertSee('このカテゴリの記事はありません。');
    }
}
