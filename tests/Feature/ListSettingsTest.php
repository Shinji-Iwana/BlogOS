<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Category;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\ListSettings\ColumnNames;
use App\Support\ListSettings\Definitions\CategoryList;
use App\Support\ListSettings\ListTable;
use App\Support\ModalMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * 一覧の表示項目の設定（D-153。docs/BLOGOS_UI.md 3-9）。カテゴリ一覧で確かめる。
 */
class ListSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected Blog $blog;

    protected Category $js;

    protected Category $basic;

    protected Category $aws;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $this->js = Category::create(['blog_id' => $this->blog->id, 'wordpress_id' => 10, 'name' => 'JavaScript', 'slug' => 'js', 'description' => 'JS の範囲']);
        $this->basic = Category::create(['blog_id' => $this->blog->id, 'wordpress_id' => 11, 'name' => '基礎', 'slug' => 'js-basic', 'parent_id' => $this->js->id]);
        $this->aws = Category::create(['blog_id' => $this->blog->id, 'wordpress_id' => 12, 'name' => 'AWS', 'slug' => 'aws']);
        // WordPress で削除されたカテゴリは出さない
        Category::create(['blog_id' => $this->blog->id, 'wordpress_id' => 13, 'name' => '削除済み', 'slug' => 'gone', 'wordpress_deleted_at' => now()]);
    }

    private function table(array $query = []): ListTable
    {
        return new ListTable(app(CategoryList::class), Request::create('/categories', 'GET', $query));
    }

    private function save(array $settings)
    {
        return $this->from(route('categories.index'))->put(route('list-settings.update', ['key' => 'categories']), ['settings' => json_encode($settings)]);
    }

    /**
     * 表示項目のポップアップ：歯車のアイコンから編集のモードで開く。テーブルの選ぶ欄は、一覧の対象・1対1（2つ先まで）・1対多・計算した項目
     */
    public function test_settings_popup(): void
    {
        $html = $this->get(route('categories.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<div id="list-categories-settings" class="blog-switch-modal site-modal list-settings-modal" data-modal-mode="edit" data-list-settings>', $html);
        // 題名は「○○一覧表示項目」。説明の文は置かない（D-153-09）
        $this->assertStringContainsString('<span class="modal-title-text">カテゴリ一覧表示項目</span>', $html);
        $this->assertStringNotContainsString('この画面の「一覧」の表', $html);
        $this->assertStringNotContainsString('list-settings-note', $html);
        // 左右の表の見出しも、スクロールしたときに行が透けて重ならない（背景は不透明）
        $this->assertMatchesRegularExpression('/\.ls-list th \{[^}]*position: sticky;[^}]*background: #fff;/', file_get_contents(public_path('css/blogos.css')));
        $this->assertMatchesRegularExpression('/table\.data\.ls-list > thead > tr > th \{[^}]*var\(--im-bg-panel-solid\)/', file_get_contents(public_path('themes/ironman/css/components/form.css')));
        $this->assertStringContainsString('action="' . route('list-settings.update', ['key' => 'categories']) . '"', $html);
        $this->assertStringContainsString('<input type="hidden" name="_method" value="PUT">', $html);
        $this->assertStringContainsString('js/list-settings.js', $html);

        preg_match('#<script type="application/json" data-ls-data>(.*?)</script>#s', $html, $json);
        $data = json_decode($json[1], true);
        $sources = array_column($data['sources'], 'label', 'key');
        $this->assertSame('カテゴリ（一覧の対象）', $sources['base']);
        $this->assertSame('親カテゴリ（1対1）', $sources['parent_id']);
        $this->assertSame('ブログ（1対1）', $sources['blog_id']);
        $this->assertSame('親カテゴリの親カテゴリ（1対1。親カテゴリの先）', $sources['parent_id/parent_id']);
        $this->assertSame('子カテゴリ（1対多）', $sources['categories@parent_id']);
        $this->assertSame('計算した項目', $sources['computed']);
        // 記事の数は計算した項目で出すため、投稿とカテゴリのつながりは出さない
        $this->assertArrayNotHasKey('post_categories@category_id', $sources);

        $items = collect($data['items'])->keyBy('key');
        $this->assertSame(['source' => 'base', 'column' => 'description', 'columnName' => '説明', 'qualified' => 'categories.description', 'name' => '説明', 'fixed' => false, 'searchable' => true], array_diff_key($items['base.description'], ['key' => 1]));
        $this->assertTrue($items['base.id']['fixed']);
        $this->assertSame('categories（親カテゴリ）.name', $items['parent_id.name']['qualified']);
        $this->assertSame('親カテゴリの名前', $items['parent_id.name']['name']);
        $this->assertSame('categories（子カテゴリ）.集計', $items['categories@parent_id.count']['qualified']);
        $this->assertSame('子カテゴリの数', $items['categories@parent_id.count']['name']);
        $this->assertSame('計算した項目.記事の数', $items['computed.posts']['qualified']);
        // 最初の設定（⑦）
        $this->assertSame([
            ['key' => 'base.id', 'label' => null, 'search' => false],
            ['key' => 'parent_id.name', 'label' => '親カテゴリ', 'search' => true],
            ['key' => 'base.name', 'label' => null, 'search' => true],
            ['key' => 'base.slug', 'label' => null, 'search' => false],
            ['key' => 'computed.posts', 'label' => '記事', 'search' => false],
        ], $data['settings']);
    }

    /**
     * 「更新」：設定を保存し、開いていた画面に戻る。知らない項目・重なった項目は除き、ID は一番上に置き、検索できない項目の検索可は外す
     */
    public function test_update_saves_normalized_settings(): void
    {
        $this->save([
            ['key' => 'base.name', 'label' => '  カテゴリ名  ', 'search' => false],
            ['key' => 'base.description', 'label' => '', 'search' => true],
            ['key' => 'categories@parent_id.count', 'label' => null, 'search' => true],
            ['key' => 'nothing.here', 'label' => 'x', 'search' => true],
            ['key' => 'base.name', 'label' => '重なり', 'search' => true],
            ['key' => 'base.id', 'label' => null, 'search' => false],
        ])->assertRedirect(route('categories.index'))->assertSessionHas('status', 'カテゴリ一覧の表示項目を更新しました。');

        $this->assertSame([
            ['key' => 'base.id', 'label' => null, 'search' => false],
            ['key' => 'base.name', 'label' => 'カテゴリ名', 'search' => false],
            ['key' => 'base.description', 'label' => null, 'search' => true],
            ['key' => 'categories@parent_id.count', 'label' => null, 'search' => true],
        ], json_decode(SystemSetting::value('list_columns.categories'), true));

        // 一覧：見出しは表示ラベル（空なら日本語名）。条件パネルは検索可の項目だけ（説明：含む、子カテゴリの数：範囲）
        $html = $this->get(route('categories.index'))->assertOk()->getContent();
        preg_match('#<table class="data list-table"[^>]*>\s*<thead>(.*?)</thead>#s', $html, $head);
        preg_match_all('#<th[^>]*>(?:<a [^>]*>)?([^<]+)#u', $head[1], $headings);
        $this->assertSame(['ID', 'カテゴリ名', '説明', '子カテゴリの数'], array_map('trim', $headings[1]));
        $this->assertStringContainsString('<td data-label="説明">JS の範囲</td>', $html);
        $this->assertMatchesRegularExpression('#<td data-label="子カテゴリの数" class="cell-num">1</td>#', $html);
        $this->assertStringContainsString('<input type="text" name="f[base.description]" value="" placeholder="含む">', $html);
        $this->assertStringContainsString('name="f[categories@parent_id.count][from]"', $html);
        $this->assertStringNotContainsString('data-list-pick=', $html);

        // 子カテゴリの数の範囲で検索
        $html = $this->get(route('categories.index', ['f' => ['categories@parent_id.count' => ['from' => '1', 'to' => '']]]))->assertOk()->getContent();
        $this->assertStringContainsString('<tr><th>子カテゴリの数</th><td>1〜</td></tr>', $html);
        $this->assertStringContainsString('<p class="list-count">全 1<span class="num-unit">件</span></p>', $html);

        // 検索可を全て外すと、条件パネルを出さない
        $this->save([['key' => 'base.id'], ['key' => 'base.name']]);
        $html = $this->get(route('categories.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('<span class="panel-title-text">条件</span>', $html);
        $this->assertStringNotContainsString('data-list-pick-modal', $html);

        // 知らない一覧・壊れた値は受け付けない
        $this->put(route('list-settings.update', ['key' => 'nothing']), ['settings' => '[]'])->assertNotFound();
        $this->from(route('categories.index'))->put(route('list-settings.update', ['key' => 'categories']), ['settings' => 'not json'])->assertSessionHasErrors('settings');
    }

    /**
     * 見出しを押すと、昇順 → 降順 → 解除（覚えない。O）。空の値は、どちらでも下。並べ替えていないときは、親子の順
     */
    public function test_sort_by_heading(): void
    {
        $names = fn (array $query) => collect($this->table($query)->rows()->items())->map(fn ($row) => Category::find($row->__id)->name)->all();

        $this->assertSame(['AWS', 'JavaScript', '基礎'], $names([]));
        $this->assertSame(['AWS', 'JavaScript', '基礎'], $names(['sort' => 'base.name', 'dir' => 'asc']));
        $this->assertSame(['基礎', 'JavaScript', 'AWS'], $names(['sort' => 'base.name', 'dir' => 'desc']));
        // 親カテゴリの名前：空（親なし）は下
        $this->assertSame(['基礎', 'AWS', 'JavaScript'], $names(['sort' => 'parent_id.name', 'dir' => 'desc']));
        // 表示項目にない項目・知らない向きは使わない
        $this->assertSame(['AWS', 'JavaScript', '基礎'], $names(['sort' => 'base.description', 'dir' => 'desc']));

        $table = $this->table();
        $item = $table->item('base.name');
        $this->assertStringContainsString('sort=base.name&dir=asc', urldecode($table->sortUrl($item)));
        $this->assertStringContainsString('sort=base.name&dir=desc', urldecode($this->table(['sort' => 'base.name', 'dir' => 'asc'])->sortUrl($item)));
        $this->assertStringNotContainsString('sort=', urldecode($this->table(['sort' => 'base.name', 'dir' => 'desc', 'page' => '2'])->sortUrl($item)));

        $html = $this->get(route('categories.index', ['sort' => 'base.name', 'dir' => 'desc']))->assertOk()->getContent();
        $this->assertStringContainsString('名前<span class="list-sort-icon" aria-label="降順">↓</span></a></th>', $html);
        // 条件パネルの「検索」で、並べ替えは残す
        $this->assertStringContainsString('<input type="hidden" name="sort" value="base.name">', $html);
    }

    /**
     * 選択のモード（虫眼鏡・「選択」）と、条件パネルの選択のポップアップ（D-153-07）
     */
    public function test_select_mode_and_pick_popup(): void
    {
        $this->assertSame('選択', ModalMode::submitLabel(ModalMode::SELECT));
        $html = $this->get(route('categories.index'))->assertOk()->getContent();
        $this->assertStringContainsString('<div id="list-categories-pick" class="blog-switch-modal site-modal list-pick-modal" data-modal-mode="select" data-list-pick-modal>', $html);
        $this->assertStringContainsString('<span data-modal-icon="select" title="選択">', $html);
        $this->assertStringContainsString('<input type="checkbox" title="全てチェック／全て外す" aria-label="全てチェック／全て外す" data-pick-all>', $html);
        $this->assertStringContainsString('<input type="text" placeholder="含む" data-pick-filter>', $html);
        $this->assertStringContainsString('<button type="button" data-pick-apply>選択</button>', $html);
    }

    /**
     * 20行を超える一覧も、1ページは50件のまま（V）。表の下は「全○件中 a〜b件を表示」とページ送り
     */
    public function test_pager_row(): void
    {
        foreach (range(1, 52) as $n) {
            Category::create(['blog_id' => $this->blog->id, 'wordpress_id' => 100 + $n, 'name' => "カテゴリ{$n}", 'slug' => "c{$n}"]);
        }
        $html = $this->get(route('categories.index'))->assertOk()->getContent();
        $this->assertStringContainsString('<p class="list-count">全 55<span class="num-unit">件</span></p>', $html);
        $this->assertStringContainsString('<p>全 55<span class="num-unit">件</span> 中 1〜50<span class="num-unit">件</span> を表示</p>', $html);
        $this->assertMatchesRegularExpression('#<p class="list-pages">.*?<strong aria-current="page">1</strong>.*?次へ »</a>#s', $html);
        $this->assertSame(50, substr_count(substr($html, strpos($html, '<tbody>', strpos($html, 'list-table'))), '<td data-label="ID"'));

        // 表の中でスクロールしても、上に残る見出しに行が透けて重ならない（見出しの背景は不透明）
        $this->assertMatchesRegularExpression('/\.list-table-scroll \.list-table thead th \{[^}]*position: sticky;[^}]*background: #fff;/', file_get_contents(public_path('css/blogos.css')));
        $this->assertMatchesRegularExpression('/\.list-table-scroll \.list-table thead th[^{]*\{[^}]*var\(--im-bg-panel-solid\)/', file_get_contents(public_path('themes/ironman/css/components/form.css')));
    }

    /**
     * 表示項目の設定をする全ての一覧（D-153-08・D-153-10・D-153-11）：最初の設定の項目は全てあり（知らない項目で列が消えない）、
     * 表は表示でき、「更新」で保存できる（題名は「○○一覧表示項目」。D-153-09）
     */
    public function test_every_fixed_list_has_valid_defaults_and_saves(): void
    {
        foreach (\App\Support\ListSettings\ListDefinitions::FIXED as $key => $class) {
            $definition = \App\Support\ListSettings\ListDefinitions::find($key);
            $list = new ListTable($definition, Request::create('/', 'GET'));
            $missing = array_diff(array_column($definition->defaults(), 'key'), array_keys($list->items()));
            $this->assertSame([], array_values($missing), "{$key} の最初の設定に、ない項目がある");
            // 題名は「画面名＋パネル名」（D-153-14）。一覧の画面は「○○一覧」、詳細の画面の中の一覧はパネル名で終わる（カテゴリ詳細関連記事。D-154-02。
            // アフィリエイト提携先詳細の教材・記事（投稿）・記事（固定ページ）。D-160-03）
            $this->assertStringEndsWith(match ($key) {
                'category-articles', 'tag-articles' => '関連記事',
                'program-materials' => 'アフィリエイト提携先詳細教材',
                'program-posts'     => 'アフィリエイト提携先詳細記事（投稿）',
                'program-pages'     => 'アフィリエイト提携先詳細記事（固定ページ）',
                // AIの費用と残高（OpenAI）の中の「登録の記録」パネル（D-182-01）
                'ai-credit-entries' => 'AIの費用と残高（OpenAI）登録の記録',
                // 編集案の画面の「履歴」パネル（D-184-03）
                'draft-histories'   => '編集案詳細履歴',
                // 管理情報詳細の「履歴」パネル（D-185-03）
                'management-histories' => '管理情報詳細履歴',
                // 投稿詳細・固定ページ詳細の「反映記録」パネル、定期実行の詳細の「履歴」パネル（D-189-02・D-189-05）
                'article-push-operations' => '記事詳細反映記録',
                'scheduled-task-detail-runs' => '定期実行詳細履歴',
                // 投稿詳細・固定ページ詳細の「品質評価」「紹介している教材」「記事同士の関係」パネル、インデックスの登録状態の画面（D-193-01・D-193-03）
                'article-evaluations' => '記事詳細品質評価',
                'article-materials'   => '記事詳細紹介している教材',
                'article-relations'   => '記事詳細記事同士の関係',
                'index-statuses'      => 'インデックスの登録状態',
                // 投稿詳細・固定ページ詳細の「AI実行履歴」「PageSpeed Insights測定履歴」パネル、編集案の画面の「指摘と対応」パネル（D-194-02・D-194-03・D-194-05）
                'article-ai-generations' => '記事詳細AI実行履歴',
                'article-pagespeed-runs' => 'PageSpeed Insights詳細測定履歴',
                'draft-revision-findings' => '編集案詳細指摘と対応',
                // 教材案一覧の「新しい教材の候補」パネル（D-197-01）
                'material-candidates' => '教材案一覧新しい教材の候補',
                default            => '一覧',
            }, $definition->title(), $key);
            $list->rows();
            foreach ($list->columns() as $index => $column) {
                $this->assertNotNull($column['item'], $key);
            }

            $this->from('/')->put(route('list-settings.update', ['key' => $key]), ['settings' => json_encode([['key' => 'base.id']])])
                ->assertRedirect('/')->assertSessionHas('status', "{$definition->title()}の表示項目を更新しました。");
        }
        // BlogOS の DB のテーブルごとの一覧も、同じキーの形で保存できる。知らないテーブルは 404
        $this->put(route('list-settings.update', ['key' => 'database.blogos-db.sync_runs']), ['settings' => json_encode([['key' => 'base.id']])])->assertRedirect();
        $this->put(route('list-settings.update', ['key' => 'database.blogos-db.no_such_table']), ['settings' => '[]'])->assertNotFound();
    }

    /**
     * 列の日本語名：テーブルごと → 共通 → 説明の最初の部分 → つながる先のテーブルの名前
     */
    public function test_column_names(): void
    {
        $this->assertSame('親カテゴリ', ColumnNames::name('categories', 'parent_id'));
        $this->assertSame('作成日時', ColumnNames::name('posts', 'created_at'));
        $this->assertSame('モデル', ColumnNames::name('ai_batches', 'model'));
        $this->assertSame('推論の深さ', ColumnNames::name('ai_batches', 'reasoning_effort'));
        $this->assertNull(ColumnNames::derive('どのブログのデータか（BlogOS のブログの番号）。'));
        $this->assertSame('状態', ColumnNames::derive('状態（running：実行中）。'));
    }
}
