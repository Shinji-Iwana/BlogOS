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
     * カテゴリ一覧の列（最初の設定。D-153 ⑦）は「ID」「親カテゴリ」「名前」「スラッグ」「記事」。ID から詳細（/categories/{id}）を開き、親カテゴリの名前も親の詳細へのリンク。
     * 名前の字下げはなくした（B）。「一覧」パネルの右端は、新規 → DB（BlogOS の DB のカテゴリの一覧）→ 設定（歯車）の順（D-153-01）
     */
    public function test_list_columns_and_links(): void
    {
        $parent = Category::where('wordpress_id', 10)->sole();
        $child = Category::where('wordpress_id', 11)->sole();
        $html = $this->get(route('categories.index'))->assertOk()->getContent();

        preg_match('#<table class="data list-table"[^>]*>\s*<thead>(.*?)</thead>#s', $html, $head);
        preg_match_all('#<th[^>]*>(?:<a [^>]*>)?([^<]+)#u', $head[1], $headings);
        $this->assertSame(['ID', '親カテゴリ', '名前', 'スラッグ', '記事'], array_map('trim', $headings[1]));
        $this->assertStringNotContainsString('JavaScript の基礎から応用まで', $html);
        // ID は詳細へ、親カテゴリの名前は親の詳細へ。名前は字下げしない
        $this->assertMatchesRegularExpression('#<td data-label="ID" class="cell-num"><a href="' . preg_quote(route('categories.show', ['id' => $child->id]), '#') . '">' . $child->id . '</a></td>\s*<td data-label="親カテゴリ"><a href="' . preg_quote(route('categories.show', ['id' => $parent->id]), '#') . '">JavaScript</a></td>\s*<td data-label="名前">基礎</td>\s*<td data-label="スラッグ">js-basic</td>\s*<td data-label="記事" class="cell-num">2</td>#u', $html);
        preg_match('#<table class="data list-table".*?</table>#s', $html, $listTable);
        $this->assertStringNotContainsString('└', $listTable[0]);
        // 上のリンクと説明
        $this->assertStringNotContainsString('DBの値と変更履歴', $html);
        // 「一覧」パネルの右端：新規 → DB（この一覧の検索条件を引き継ぐ。D-153-12）→ 設定（歯車）
        $this->assertMatchesRegularExpression('#<span class="panel-title-text">一覧</span>\s*<span class="panel-title-icons">\s*<button type="button" class="btn-secondary panel-icon-button" data-modal-open="category-create-modal" data-modal-mode="create" title="新規".*?</button>\s*<a href="' . preg_quote(route('database.blogos-db.index', ['table' => 'categories']), '#') . '\?searched=1[^"]*" class="btn-secondary panel-icon-button panel-icon-link" title="DB（カテゴリ一覧）".*?</a>\s*(?:\{\{--.*?--\}\}\s*)?<button type="button" class="btn-secondary panel-icon-button" data-modal-open="list-categories-settings" data-modal-mode="edit" title="表示項目"#su', $html);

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

        // 上のリンクは「カテゴリ一覧」だけ（「DBの値と変更履歴」はなくし、「詳細」パネルの DB のアイコンにした。D-143-02・D-143-03。末尾の「へ」は外した。D-159-07）
        $this->assertStringContainsString('<p><a href="' . route('categories.index') . '">カテゴリ一覧</a></p>', $html);
        $this->assertStringNotContainsString('DBの値と変更履歴', $html);
        $this->assertStringNotContainsString('カテゴリの一覧に戻る', $html);
        // 「詳細」パネル：右端に鉛筆（編集）、ごみ箱（削除）、DB（BlogOS の DB のカテゴリの詳細。ツールチップ「DB（カテゴリ詳細）」。D-144-01）の順（モード → DB。D-153-01）。表は親カテゴリ（親 -> 子の形）・名前・スラッグ（URL のリンク）・説明
        $this->assertMatchesRegularExpression('/<span class="panel-title-text">詳細<\/span>\s*<span class="panel-title-icons">\s*<button type="button" class="btn-secondary panel-icon-button" data-modal-open="term-edit-modal" title="編集".*?<button type="button" class="btn-secondary panel-icon-button panel-icon-delete" data-modal-open="term-delete-modal" title="削除".*?<\/button>\s*<a href="' . preg_quote(route('database.blogos-db.show', ['table' => 'categories', 'id' => $child->id]), '/') . '" class="btn-secondary panel-icon-button panel-icon-link" title="DB（カテゴリ詳細）"/su', $html);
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
            ->assertSeeInOrder(['<section class="panel list-panel"', '<span class="panel-title-text">一覧</span>', 'data-modal-open="category-create-modal" data-modal-mode="create" title="新規"', 'data-modal-open="category-planning-modal" data-modal-mode="ai" title="企画"', 'title="DB（カテゴリ一覧）"', 'title="表示項目"', '>名前</a></th>'], false)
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
     * 一覧パネルの AI のアイコン「企画」（D-155-02）：子カテゴリ案一覧と同じ「子カテゴリの企画」のポップアップを開き、記事の企画（単位は足りない子カテゴリ）へ送る。
     * 入力の誤りで戻ったときは、ポップアップを開いたままにして、中に誤りを出す（上の flash は出さない）
     */
    public function test_category_planning_popup_from_list_panel(): void
    {
        config(['services.openai.key' => null]);
        $js = Category::where('slug', 'js')->sole();

        $html = $this->get(route('categories.index'))->assertOk()->getContent();
        $this->assertStringContainsString('<div id="category-planning-modal" class="blog-switch-modal site-modal" data-modal-mode="ai"', $html);
        $this->assertStringContainsString('<form method="POST" action="' . route('topics.store') . '">', $html);
        $this->assertStringContainsString('<input type="hidden" name="unit" value="categories">', $html);
        $this->assertStringContainsString('<input type="hidden" name="_form" value="category-planning">', $html);
        // 親カテゴリだけ（子カテゴリの数を付ける）
        $this->assertStringContainsString('<option value="' . $js->id . '" >JavaScript（子カテゴリ 1個）</option>', $html);
        $this->assertStringNotContainsString('>基礎（子カテゴリ', $html);
        $this->assertDoesNotMatchRegularExpression('#id="category-planning-modal"[^>]*data-modal-autoopen#', $html);

        $this->from(route('categories.index'))->post(route('topics.store'), [
            'selected_blog_id' => $this->blog->id, '_form' => 'category-planning', 'unit' => 'categories', 'category_id' => $js->id, 'execution_method' => 'manual',
        ])->assertRedirect();
        $this->assertStringContainsString('親カテゴリの、足りない子カテゴリ', \App\Models\AiGeneration::sole()->input);

        $this->from(route('categories.index'))->post(route('topics.store'), [
            'selected_blog_id' => $this->blog->id, '_form' => 'category-planning', 'unit' => 'categories', 'category_id' => $js->id, 'execution_method' => 'unknown',
        ])->assertRedirect(route('categories.index'));
        $html = $this->get(route('categories.index'))->getContent();
        $this->assertMatchesRegularExpression('#id="category-planning-modal"[^>]*data-modal-autoopen#', $html);
    }

    /**
     * 子カテゴリ案詳細の「登録」（D-152-01・D-152-02・D-154-03）：カテゴリ一覧の＋と同じポップアップを、案の親カテゴリ・名前・スラッグ・範囲（説明）を入れて開き、
     * WordPress にカテゴリを作って、案を「採用」にし、子カテゴリ案詳細に戻る。「見送り」はそのまま
     */
    public function test_register_category_from_suggestion(): void
    {
        $javascript = Category::where('wordpress_id', 10)->sole();
        $make = fn (array $values) => \App\Models\TopicSuggestion::create($values + ['blog_id' => $this->blog->id, 'type' => 'category', 'category_id' => $javascript->id, 'status' => \App\Enums\SuggestionStatus::Pending]);
        $suggestion = $make(['title' => '配列・コレクション', 'slug' => 'js-array', 'scope' => '配列と "Map"・<Set> を扱います。']);

        $html = $this->get(route('categories.suggestions.show', ['id' => $suggestion->id]))->assertOk()->getContent();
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

        // 登録：WordPress に作り（説明は案の範囲）、案を採用にして、子カテゴリ案詳細に戻る
        $this->from(route('categories.suggestions.show', ['id' => $suggestion->id]))->post(route('categories.store'), [
            'selected_blog_id' => $this->blog->id, '_form' => 'category-create', 'approved' => '1', 'suggestion_id' => $suggestion->id,
            'values' => ['name' => '配列・コレクション', 'slug' => 'js-array', 'parent' => 10, 'description' => '配列と "Map"・<Set> を扱います。'],
        ])->assertSessionHasNoErrors()->assertRedirect(route('categories.suggestions.show', ['id' => $suggestion->id]))
            ->assertSessionHas('status', 'カテゴリ「配列・コレクション」を WordPress に作り、子カテゴリの案「配列・コレクション」を採用にしました。');
        $array = Category::where('slug', 'js-array')->sole();
        $this->assertSame($javascript->id, $array->parent_id);
        $this->assertSame('配列と "Map"・<Set> を扱います。', collect($this->wp->lists['categories'])->firstWhere('slug', 'js-array')['description'] ?? null);
        $this->assertSame(\App\Enums\SuggestionStatus::Accepted, $suggestion->fresh()->status);
        $this->assertNotNull($suggestion->fresh()->reviewed_at);

        // 確認待ちでない案（採用にした後など）では作らない。ポップアップを開いたまま、中に誤りを出す（案の ID は残す）
        $this->from(route('categories.suggestions.show', ['id' => $suggestion->id]))->post(route('categories.store'), [
            'selected_blog_id' => $this->blog->id, '_form' => 'category-create', 'approved' => '1', 'suggestion_id' => $suggestion->id,
            'values' => ['name' => 'もう一度', 'slug' => 'js-again', 'parent' => 10],
        ])->assertRedirect(route('categories.suggestions.show', ['id' => $suggestion->id]))->assertSessionHasErrors('suggestion_id');
        $this->assertNull(Category::where('slug', 'js-again')->first());
        // 戻った画面（このテストの続けての要求では、戻したときの誤りが次の画面に届かないため、画面だけを描いて確かめる。上の編集のテストと同じ）
        $data = $this->get(route('categories.suggestions.show', ['id' => $suggestion->id]))->assertOk()->original->getData();
        $session = app('session.store');
        $session->put('_old_input', ['_form' => 'category-create', 'approved' => '1', 'suggestion_id' => (string) $suggestion->id, 'values' => ['name' => 'もう一度', 'slug' => 'js-again', 'parent' => '10']]);
        request()->setLaravelSession($session);
        $errors = (new \Illuminate\Support\ViewErrorBag())->put('default', new \Illuminate\Support\MessageBag(['suggestion_id' => ['この子カテゴリの案は、もう確認待ちではありません。画面を開き直してください。']]));
        $html = view('categories.suggestions.show', ['errors' => $errors] + $data)->render();
        $this->assertMatchesRegularExpression('#id="category-create-modal"[^>]*data-modal-autoopen#', $html);
        $this->assertStringContainsString('この子カテゴリの案は、もう確認待ちではありません。', $html);
        $this->assertStringContainsString('<input type="hidden" name="suggestion_id" value="' . $suggestion->id . '">', $html);

        // ＋から登録したとき（案の ID なし）は、今までどおりカテゴリの詳細へ
        $this->post(route('categories.store'), ['selected_blog_id' => $this->blog->id, 'approved' => '1', 'values' => ['name' => 'DOM', 'slug' => 'js-dom', 'parent' => 10]])
            ->assertRedirect(route('categories.show', ['id' => Category::where('slug', 'js-dom')->value('id') ?? 0]));
    }

    /**
     * カテゴリ一覧の条件パネル（D-153-06）：最初の設定では、検索可の「親カテゴリ」（選択のポップアップ）と「名前」（含む）。
     * 以前の「親カテゴリ」の選ぶ欄（?parent=。子・孫も出す）はなくした（M）。検索すると、一覧パネルの一番上に「検索条件」の2列の表（解除はなし。T）
     */
    public function test_filter_by_parent_category(): void
    {
        $javascript = Category::where('wordpress_id', 10)->sole();
        $basic = Category::where('wordpress_id', 11)->sole();

        // 初めて開いたとき：指定なし。全てのカテゴリを出し、「検索条件」は出さない。「条件」パネルは「一覧」パネルの上
        $html = $this->get(route('categories.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<span class="panel-title-text">条件</span>.*?<span class="list-filter-label">親カテゴリ</span>\s*<div class="list-pick" data-list-pick="f\[parent_id.name\]".*?placeholder="（指定なし）".*?<span class="list-filter-label">名前</span>\s*<input type="text" name="f\[base.name\]" value="" placeholder="含む">.*?<button type="submit" class="btn-secondary">検索</button>#su', $html);
        $this->assertStringNotContainsString('name="parent"', $html);
        // 一覧パネルには「検索条件」を出さない（履歴パネルには、直近7日の更新日時の「検索条件」が出る。D-162-01）
        $this->assertStringNotContainsString('検索条件', substr($html, 0, strpos($html, 'id="list-categories-histories-panel"')));
        $this->assertStringContainsString('検索条件', substr($html, strpos($html, 'id="list-categories-histories-panel"')));
        $this->assertStringContainsString('<p class="list-count">全 3<span class="num-unit">件</span></p>', $html);
        $this->assertStringContainsString('<p>全 3<span class="num-unit">件</span> を表示</p>', $html);
        // ページが1つでも、ページ送りを「« 前へ 1 次へ »」で出す（前へ・次へは押せない。D-166-01）
        $this->assertMatchesRegularExpression('/<p>全 3<span class="num-unit">件<\/span> を表示<\/p>\s*<p class="list-pages">\s*<span>« 前へ<\/span>\s*<strong aria-current="page">1<\/strong>\s*<span>次へ »<\/span>\s*<\/p>/u', $html);
        $this->assertLessThan(strpos($html, '<span class="panel-title-text">一覧</span>'), strpos($html, '<span class="panel-title-text">条件</span>'));
        // 選択のポップアップの選択肢は、一覧の行の親カテゴリ（と「（なし）」）だけ
        preg_match('#<script type="application/json" data-pick-options>(.*?)</script>#s', $html, $options);
        $this->assertSame([[(string) $javascript->id, 'JavaScript'], ['__null__', '（なし）']], json_decode($options[1], true));

        // 親カテゴリを選んで検索：その子だけ（孫は出さない）。「検索条件」の表
        $html = $this->get(route('categories.index', ['f' => ['parent_id.name' => [(string) $javascript->id]]]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<span class="panel-title-text">一覧</span>.*?</h2>\s*<p class="list-conditions-title">検索条件</p>\s*<table class="data detail-table list-conditions">\s*<tr><th>親カテゴリ</th><td>JavaScript</td></tr>\s*</table>\s*<p class="list-count">全 1<span class="num-unit">件</span></p>#su', $html);
        $this->assertStringContainsString('<input type="hidden" name="f[parent_id.name][]" value="' . $javascript->id . '">', $html);
        $this->assertStringContainsString('<td data-label="名前">基礎</td>', $html);
        $this->assertStringNotContainsString('<td data-label="名前">未分類</td>', $html);
        // 「（なし）」も選べる（親のないカテゴリ）。複数は「 / 」でつなぐ（D-132-02）
        $html = $this->get(route('categories.index', ['f' => ['parent_id.name' => [(string) $javascript->id, '__null__']]]))->assertOk()->getContent();
        $this->assertStringContainsString('<tr><th>親カテゴリ</th><td>JavaScript / （なし）</td></tr>', $html);
        $this->assertStringContainsString('<p class="list-count">全 3<span class="num-unit">件</span></p>', $html);

        // 名前の「含む」
        $html = $this->get(route('categories.index', ['f' => ['base.name' => '基']]))->assertOk()->getContent();
        $this->assertStringContainsString('<tr><th>名前</th><td>「基」を含む</td></tr>', $html);
        $this->assertStringContainsString('<p class="list-count">全 1<span class="num-unit">件</span></p>', $html);
        // 条件パネルにない項目（スラッグ）の条件も、URL にあれば使い、「検索条件」の表に項目の名前で出す（引き継いだ条件のため。D-153-16）
        $this->get(route('categories.index', ['f' => ['base.slug' => 'zzz']]))->assertOk()->assertSee('<p class="list-count">全 0<span class="num-unit">件</span></p>', false)
            ->assertSee('<tr><th>スラッグ</th><td>「zzz」を含む</td></tr>', false)
            ->assertSee('<input type="hidden" name="f[base.slug]" value="zzz">', false);
        // 以前の ?parent= は使わない
        $this->get(route('categories.index', ['parent' => $javascript->id]))->assertOk()->assertSee('<p class="list-count">全 3<span class="num-unit">件</span></p>', false);
        $this->assertNotNull($basic);
    }

    /**
     * カテゴリ詳細の「関連記事」パネル：このカテゴリが付いた投稿（D-145-02）。一覧パネルと同じ部品で、「検索条件」・見出しでの並べ替え・ページ送り・設定のアイコン（D-154-02）。
     * 条件パネル・DB のアイコン・履歴パネルは出さない
     */
    public function test_related_posts_panel(): void
    {
        $basic = Category::where('wordpress_id', 11)->sole();
        $post = \App\Models\Post::where('wordpress_id', 101)->sole();
        \App\Models\ArticleManagement::create(['blog_id' => $this->blog->id, 'post_id' => $post->id, 'article_type' => 'acquisition']);

        $html = $this->get(route('categories.show', ['id' => $basic->id]))->assertOk()->getContent();
        // 「詳細」パネルの下に「関連記事」パネル。題名の行は設定（歯車）のアイコンだけ。「検索条件」はカテゴリ：このカテゴリ
        $this->assertLessThan(strpos($html, '<span class="panel-title-text">関連記事</span>'), strpos($html, '<span class="panel-title-text">詳細</span>'));
        $this->assertMatchesRegularExpression('#<section class="panel list-panel" id="[^"]+-panel">\s*<h2[^>]*>\s*<span class="panel-title-text">関連記事</span>\s*<span class="panel-title-icons">\s*<button type="button" class="btn-secondary panel-icon-button" data-modal-open="[^"]+-settings" data-modal-mode="edit" title="表示項目"#u', $html);
        $this->assertMatchesRegularExpression('#<span class="panel-title-text">関連記事</span>.*?<p class="list-conditions-title">検索条件</p>\s*<table class="data detail-table list-conditions">\s*<tr><th>カテゴリ</th><td>基礎</td></tr>\s*</table>\s*<p class="list-count">全 2<span class="num-unit">件</span></p>#su', $html);
        $this->assertStringNotContainsString('<span class="panel-title-text">条件</span>', $html);
        $this->assertStringNotContainsString('<span class="panel-title-text">履歴</span>', $html);
        $this->assertStringNotContainsString('title="DB（投稿', $html);
        // 見出し：ID・タイトル・ステータス・記事種類・公開日（並べ替えていないときは公開日の新しい順。見出しに ↓）
        $this->assertMatchesRegularExpression('#<th class="list-sortable"><a [^>]*>ID</a></th>\s*<th class="list-sortable"><a [^>]*>タイトル</a></th>\s*<th class="list-sortable"><a [^>]*>ステータス</a></th>\s*<th class="list-sortable"><a [^>]*>記事種類</a></th>\s*<th class="list-sortable"><a [^>]*>公開日<span class="list-sort-icon" aria-label="降順">↓</span></a></th>#u', $html);
        // タイトルは投稿一覧と同じく記事の詳細へ。ステータスと記事種類は日本語
        $this->assertMatchesRegularExpression('#<td data-label="タイトル"><a href="' . preg_quote(route('articles.show', ['type' => 'posts', 'id' => $post->id]), '#') . '">Title 101</a></td>\s*<td data-label="ステータス">公開済み</td>\s*<td data-label="記事種類">集客記事</td>#u', $html);
        // 表示項目のポップアップの題名は「画面名＋パネル名＋表示項目」
        $this->assertStringContainsString('<span class="modal-title-text">カテゴリ詳細関連記事表示項目</span>', $html);
        $this->assertStringContainsString('action="' . route('list-settings.update', ['key' => 'category-articles']) . '"', $html);

        // 見出しで並べ替え（タイトルの昇順）。ページ送り・並べ替えは、このカテゴリの詳細の URL のまま
        $html = $this->get(route('categories.show', ['id' => $basic->id, 'sort' => 'base.title_raw', 'dir' => 'asc']))->assertOk()->getContent();
        $this->assertStringContainsString('タイトル<span class="list-sort-icon" aria-label="昇順">↑</span>', $html);

        // 親カテゴリ（JavaScript）には、直接付いた投稿（101）だけ。カテゴリ一覧の「記事」の数と同じ
        $javascript = Category::where('wordpress_id', 10)->sole();
        $this->get(route('categories.show', ['id' => $javascript->id]))->assertOk()->assertSee('<p class="list-count">全 1<span class="num-unit">件</span></p>', false)->assertSee('<tr><th>カテゴリ</th><td>JavaScript</td></tr>', false);
        // 投稿のないカテゴリ
        $this->get(route('categories.show', ['id' => Category::where('wordpress_id', 1)->value('id')]))->assertOk()->assertSee('このカテゴリの記事はありません。');
    }
}
