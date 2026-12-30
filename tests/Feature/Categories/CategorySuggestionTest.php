<?php

namespace Tests\Feature\Categories;

use App\Enums\SuggestionStatus;
use App\Models\Blog;
use App\Models\Category;
use App\Models\TopicSuggestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 子カテゴリ案一覧（/categories/suggestions。D-149-02・D-154-03）：一覧の共通ルール（条件パネル＋一覧パネル）。最初は確認待ちの案だけ。
 * 子カテゴリ案詳細（/categories/suggestions/{id}）：案の内容の2列の表と、パネルの中の「登録」「見送り」。
 */
class CategorySuggestionTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_category_suggestions_are_listed(): void
    {
        $this->actingAs(User::factory()->create());
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $other = Blog::create(['home' => 'https://other.example.test', 'display_name' => 'Other Blog']);
        $js = Category::create(['blog_id' => $blog->id, 'wordpress_id' => 10, 'name' => 'JavaScript', 'slug' => 'js']);
        $aws = Category::create(['blog_id' => $blog->id, 'wordpress_id' => 20, 'name' => 'AWS', 'slug' => 'aws']);
        $make = fn (array $values) => TopicSuggestion::create($values + ['blog_id' => $blog->id, 'type' => 'category', 'status' => SuggestionStatus::Pending]);

        $low = $make(['category_id' => $js->id, 'title' => 'イベント', 'slug' => 'js-event', 'priority' => 'low']);
        $high = $make(['category_id' => $js->id, 'title' => '配列', 'slug' => 'js-array', 'priority' => 'high', 'scope' => '配列の操作を扱う', 'roadmap_step' => '基礎の後',
            'reason' => '配列の記事がない', 'duplicate_note' => '同じ名前・スラッグのカテゴリが既にあります。', 'sources' => ['https://developer.mozilla.org/ja/', 'https://support.microsoft.com/en-us/excel/get-started/insert-or-delete-a-worksheet-in-excel-and-keep-the-tabs']]);
        $awsSuggestion = $make(['category_id' => $aws->id, 'title' => 'Lambda', 'slug' => 'aws-lambda', 'priority' => 'medium']);
        // 出さないもの：採用・見送りにした案、記事の案、ほかのブログの案
        $make(['category_id' => $js->id, 'title' => '採用した案', 'slug' => 'js-accepted', 'status' => SuggestionStatus::Accepted]);
        $make(['category_id' => $js->id, 'title' => '見送った案', 'slug' => 'js-rejected', 'status' => SuggestionStatus::Rejected]);
        $make(['category_id' => $js->id, 'type' => 'article', 'title' => '最初の記事の案']);
        TopicSuggestion::create(['blog_id' => $other->id, 'type' => 'category', 'status' => SuggestionStatus::Pending, 'title' => 'ほかのブログの案', 'slug' => 'other']);

        $html = $this->get(route('categories.suggestions.index'))->assertOk()->getContent();
        $this->assertStringContainsString('<p><a href="' . route('categories.index') . '">カテゴリ一覧</a></p>', $html);
        // 並び：親カテゴリはカテゴリ一覧と同じ順（AWS → JavaScript）、その中は優先度の順
        preg_match_all('#<td data-label="ID"[^>]*><a href="[^"]*/categories/suggestions/(\d+)">#', $html, $ids);
        $this->assertSame([(string) $awsSuggestion->id, (string) $high->id, (string) $low->id], $ids[1]);
        $this->assertStringContainsString('<h1>子カテゴリ案一覧</h1>', $html);
        // 条件パネル（状態は確認待ちを選んだ状態）→ 一覧パネル（「検索条件」は状態：確認待ち）
        // （正規表現の .*? の連なりは、大きな画面でバックトラックの上限を超えることがあるため、順の確認で見る）
        $this->assertSeeInOrderHtml($html, ['<span class="panel-title-text">条件</span>', '<span class="list-filter-label">親カテゴリ</span>', '<span class="list-filter-label">名前</span>',
            '<span class="list-filter-label">優先度</span>', '<span class="list-filter-label">状態</span>', 'name="f[base.status][]" value="pending" checked>']);
        $this->assertMatchesRegularExpression('#<span class="panel-title-text">一覧</span>.*?<tr><th>状態</th><td>確認待ち</td></tr>\s*</table>\s*<p class="list-count">全 3<span class="num-unit">件</span></p>#su', $html);
        // 一覧には「登録」「見送り」を出さない（詳細の画面に置く）。変更履歴のテーブルがないため、履歴パネルは出ない
        $this->assertStringNotContainsString('data-category-prefill', $html);
        $this->assertStringNotContainsString(route('topics.review', ['id' => $high->id]), $html);
        $this->assertStringNotContainsString('<span class="panel-title-text">履歴</span>', $html);
        $this->assertStringContainsString('<a href="' . route('categories.show', ['id' => $js->id]) . '">JavaScript</a>', $html);
        foreach (['採用した案', '見送った案', '最初の記事の案', 'ほかのブログの案'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $html);
        }
        // 状態の条件を外すと、採用・見送りにした案も出す（記事の案・ほかのブログの案は出さない）
        $html = $this->get(route('categories.suggestions.index', ['searched' => 1]))->assertOk()->getContent();
        $this->assertStringContainsString('<p class="list-count">全 5<span class="num-unit">件</span></p>', $html);
        $this->assertStringContainsString('採用した案', $html);
        $this->assertStringNotContainsString('最初の記事の案', $html);

        // 詳細：項目名と値の表。DB のアイコンだけ（編集・削除はなし）。表の下の右端に「登録」「見送り」（パネルの中）
        $html = $this->get(route('categories.suggestions.show', ['id' => $high->id]))->assertOk()->getContent();
        $this->assertStringContainsString('<h1>子カテゴリ案：配列</h1>', $html);
        $this->assertStringContainsString('<a href="' . route('categories.suggestions.index') . '">子カテゴリ案一覧</a>', $html);
        $this->assertMatchesRegularExpression('#<span class="panel-title-text">詳細</span>\s*<span class="panel-title-icons">\s*<a href="' . preg_quote(route('database.blogos-db.show', ['table' => 'topic_suggestions', 'id' => $high->id]), '#') . '"[^>]*title="DB（記事の題材の提案詳細）"#u', $html);
        // 題名の行の右端のアイコンは DB だけ（編集・削除のボタンはない。画面全体には、共通の部品の編集のモードのポップアップがあるため、アイコンの部分だけで見る）
        $start = strpos($html, '<span class="panel-title-text">詳細</span>');
        $titleRow = substr($html, $start, strpos($html, '</h2>', $start) - $start);
        $this->assertStringContainsString('title="DB（記事の題材の提案詳細）"', $titleRow);
        $this->assertStringNotContainsString('<button', $titleRow);
        $this->assertStringNotContainsString('term-delete-modal', $html);
        $this->assertMatchesRegularExpression('#<tr>\s*<th>ID</th>\s*<td\s*>' . $high->id . '</td>\s*</tr>\s*<tr>\s*<th>親カテゴリ</th>\s*<td\s*><a href="' . preg_quote(route('categories.show', ['id' => $js->id]), '#') . '">JavaScript</a></td>#u', $html);
        // 根拠の URL は切らずに全部出す（D-155-01）
        $this->assertSeeInOrderHtml($html, ['<th>名前</th>', '配列', '<th>スラッグ</th>', 'js-array', '<th>範囲</th>', '配列の操作を扱う', '<th>ロードマップの中の位置</th>', '基礎の後',
            '<th>優先度</th>', '高', '<th>理由</th>', '配列の記事がない', '<th>重複の可能性</th>', '同じ名前・スラッグのカテゴリが既にあります。', '<th>根拠</th>', 'https://developer.mozilla.org/ja/', '>https://support.microsoft.com/en-us/excel/get-started/insert-or-delete-a-worksheet-in-excel-and-keep-the-tabs</a>',
            '<th>状態</th>', '確認待ち', '<th>作成日時</th>', '<th>更新日時</th>', '</table>', '<div class="panel-actions">', '>登録</button>', 'action="' . route('topics.review', ['id' => $high->id]) . '"', '見送り</button>', '</div>', '</section>']);
        $this->assertStringContainsString('data-category-prefill', $html);
        $this->assertStringContainsString('<div id="category-create-modal"', $html);
        // ほかのブログの案・記事の案は開けない
        $this->get(route('categories.suggestions.show', ['id' => TopicSuggestion::where('title', 'ほかのブログの案')->value('id')]))->assertNotFound();
        $this->get(route('categories.suggestions.show', ['id' => TopicSuggestion::where('title', '最初の記事の案')->value('id')]))->assertNotFound();

        // 見送りは、記事の企画と同じ送り先。送った後は、詳細に戻る。確認待ちでなくなった案には「登録」「見送り」を出さない
        $this->from(route('categories.suggestions.show', ['id' => $low->id]))
            ->post(route('topics.review', ['id' => $low->id]), ['selected_blog_id' => $blog->id, 'action' => 'reject'])
            ->assertRedirect(route('categories.suggestions.show', ['id' => $low->id]));
        $this->assertSame(SuggestionStatus::Rejected, $low->fresh()->status);
        $html = $this->get(route('categories.suggestions.show', ['id' => $low->id]))->assertOk()->getContent();
        $this->assertStringNotContainsString('<div class="panel-actions">', $html);
        $this->assertMatchesRegularExpression('#<th>状態</th>\s*<td\s*>不採用</td>#u', $html);
        $this->assertStringContainsString('<p class="list-count">全 2<span class="num-unit">件</span></p>', $this->get(route('categories.suggestions.index'))->getContent());

        // カテゴリ一覧の上のリンクから開く（右に「カテゴリごとのアイキャッチ」。D-188-02）
        // カテゴリの立ち上げのリンクは、カテゴリ一覧の上からは外した（D-151-01）
        $this->get(route('categories.index'))->assertOk()
            ->assertSee('<p><a href="' . route('categories.suggestions.index') . '">子カテゴリ案一覧</a> / <a href="' . route('images.eyecatches') . '">カテゴリごとのアイキャッチ</a></p>', false)
            ->assertDontSee('カテゴリの立ち上げ（新しいカテゴリを作る）');
    }

    /**
     * 一覧パネルの右端の AI（OpenAI）のアイコン「企画」から、AI のモードのポップアップを開いて、子カテゴリの案を企画する（D-150-02）
     */
    public function test_planning_popup(): void
    {
        $this->actingAs(User::factory()->create());
        config(['services.openai.key' => null]);
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true, 'quality_profile' => 'si-note']);
        $js = Category::create(['blog_id' => $blog->id, 'wordpress_id' => 10, 'name' => 'JavaScript', 'slug' => 'js']);
        Category::create(['blog_id' => $blog->id, 'wordpress_id' => 11, 'name' => '基礎', 'slug' => 'js-basic', 'parent_id' => $js->id]);
        Category::create(['blog_id' => $blog->id, 'wordpress_id' => 12, 'name' => 'DOM', 'slug' => 'js-dom', 'parent_id' => $js->id]);
        $aws = Category::create(['blog_id' => $blog->id, 'wordpress_id' => 20, 'name' => 'AWS', 'slug' => 'aws']);

        $html = $this->get(route('categories.suggestions.index'))->assertOk()->getContent();
        // 一覧パネルの題名の行の右端のアイコン（ツールチップ「企画」）
        $this->assertMatchesRegularExpression('#<span class="panel-title-text">一覧</span>\s*<span class="panel-title-icons">\s*<button type="button" class="btn-secondary panel-icon-button" data-modal-open="category-planning-modal" data-modal-mode="ai" title="企画" aria-label="企画"><svg#u', $html);
        // ポップアップ：送り先は記事の企画（単位は親カテゴリの、足りない子カテゴリ）。親カテゴリは、子カテゴリの数を付けて、カテゴリ一覧と同じ順
        $this->assertStringContainsString('<form method="POST" action="' . route('topics.store') . '">', $html);
        $this->assertStringContainsString('<input type="hidden" name="unit" value="categories">', $html);
        $this->assertStringContainsString('<input type="hidden" name="_form" value="category-planning">', $html);
        $this->assertMatchesRegularExpression('#<option value="' . $aws->id . '" >AWS（子カテゴリ 0個）</option>\s*<option value="' . $js->id . '" >JavaScript（子カテゴリ 2個）</option>#u', $html);
        $this->assertStringNotContainsString('>基礎（子カテゴリ', $html);
        $this->assertStringContainsString('選んだ親カテゴリの下に、足りない子カテゴリ（名前・スラッグ・範囲・ロードマップの中の位置）の案を出します。</p>', $html);
        $this->assertStringContainsString('Web検索ありの API 実行で、1回あたり約 $0.05 です。</p>', $html);
        // 初めて開いたときは、ポップアップを閉じたまま
        $this->assertDoesNotMatchRegularExpression('#id="category-planning-modal"[^>]*data-modal-autoopen#', $html);

        // 実行（手動実行）：記事の企画と同じく、AI の実行を作る
        $this->from(route('categories.suggestions.index'))->post(route('topics.store'), [
            'selected_blog_id' => $blog->id, '_form' => 'category-planning', 'unit' => 'categories', 'category_id' => $js->id, 'notes' => '', 'execution_method' => 'manual',
        ])->assertRedirect();
        $generation = \App\Models\AiGeneration::sole();
        $this->assertStringContainsString('親カテゴリの、足りない子カテゴリ', $generation->input);

        // 入力の誤りで戻ったときは、ポップアップを開いたままにして、中に誤りを出す
        $this->from(route('categories.suggestions.index'))->post(route('topics.store'), [
            'selected_blog_id' => $blog->id, '_form' => 'category-planning', 'unit' => 'categories', 'category_id' => $js->id, 'notes' => 'React に重点', 'execution_method' => 'unknown',
        ])->assertRedirect(route('categories.suggestions.index'));
        $html = $this->get(route('categories.suggestions.index'))->getContent();
        $this->assertMatchesRegularExpression('#id="category-planning-modal"[^>]*data-modal-autoopen#', $html);
        $this->assertStringContainsString('>React に重点</textarea>', $html);
        $this->assertMatchesRegularExpression('#<option value="' . $js->id . '" selected>JavaScript#u', $html);
    }

    public function test_empty_state(): void
    {
        $this->actingAs(User::factory()->create());
        Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);

        $this->get(route('categories.suggestions.index'))->assertOk()->assertSee('条件に合う子カテゴリの案はありません。');
    }

    /**
     * 文字列が、この順に出てくること
     *
     * @param  list<string>  $parts
     */
    private function assertSeeInOrderHtml(string $html, array $parts): void
    {
        $offset = 0;
        foreach ($parts as $part) {
            $found = strpos($html, $part, $offset);
            $this->assertNotFalse($found, '見つからない（または順が違う）：' . $part);
            $offset = $found + strlen($part);
        }
    }
}
