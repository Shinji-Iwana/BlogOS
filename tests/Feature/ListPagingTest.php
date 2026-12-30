<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * 一覧のページ送り（D-215・D-216）：画面全体を読み込み直さず、一覧の「全○件」・表・ページ送りだけを入れ替える（public/js/blogos.js）。
 * ポップアップを開く要素は、入れ替えた行の中でも開けるよう、画面全体で受ける（layouts/header）
 */
class ListPagingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $this->actingAs(User::factory()->create());
    }

    public function test_list_panel_keeps_count_table_and_pager_together(): void
    {
        $html = $this->get(route('articles.index', ['type' => 'posts']))->assertOk()
            // 入れ替える部分（「全○件」→ 表 → ページ送り）が、並んだ要素になっている
            ->assertSeeInOrder(['id="list-articles-posts-panel">', '<p class="list-count">全 0<span class="num-unit">件</span></p>', '<div class="list-table-scroll" data-list-scroll>', '<nav class="list-pager"'], false)
            ->getContent();

        // ふつうの一覧は、画面ごと読み込み直す印を付けない
        $this->assertStringNotContainsString('id="list-articles-posts-panel" data-list-reload', $html);
        // ポップアップを開く要素は、画面全体で受ける（以前の、要素ごとに付ける形はやめた）
        $this->assertStringContainsString("event.target.closest('[data-modal-open]')", $html);
        $this->assertStringNotContainsString("document.querySelectorAll('[data-modal-open]').forEach", $html);
    }

    public function test_eyecatch_list_reloads_whole_screen(): void
    {
        // 行の「編集」で開くポップアップの値を、画面のスクリプトがこのページの行の分だけ持つため、画面ごと読み込み直す
        $this->get(route('images.eyecatches'))->assertOk()
            ->assertSee('id="list-eyecatches-panel" data-list-reload>', false);
    }

    public function test_scripts_and_styles(): void
    {
        $js = file_get_contents(public_path('js/blogos.js'));
        $this->assertStringContainsString('function initListPaging()', $js);
        $this->assertStringContainsString("closest('.list-pager a[href]')", $js);
        $this->assertStringContainsString("pager.closest('[data-list-reload]')", $js);
        $this->assertStringContainsString("notify('blogos:list-replaced'", $js);
        $this->assertStringContainsString('window.history.replaceState', $js);

        $this->assertStringContainsString("document.addEventListener('blogos:list-replaced', fitTables);", file_get_contents(public_path('js/list-settings.js')));
        $this->assertStringContainsString('.list-loading {', file_get_contents(public_path('css/blogos.css')));
        // 一覧パネルと表だけの画面の部品の両方で読んでも、動きは1回だけ付ける（D-216-01）
        $this->assertStringContainsString('if (window.BlogOSListSettingsLoaded) {', file_get_contents(public_path('js/list-settings.js')));
    }

    /**
     * 古いページ送り（Laravel の links() の既定。partials/pagination）と表示件数の行（partials/history-count）を使う表は、もうない。
     * どの表も、共通のページ送り（partials/list/pager）で、表の中だけを入れ替える（D-216-01）
     */
    public function test_no_legacy_pagers_remain(): void
    {
        $legacy = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            $source = $file->getContents();
            if (preg_match('/->links\(\)|@include\(\'partials\.history-count\'/', $source)) {
                $legacy[] = str_replace('\\', '/', $file->getRelativePathname());
            }
        }
        $this->assertSame([], $legacy);
    }

    /**
     * 移した表は「全○件」→ 表 → 共通のページ送りの順に並ぶ（AIのまとめて実行の作成。対象の記事の表）。
     * 行を押すと開くカテゴリごとの記事種類の表は、ページ送りで入れ替えても開けるよう、画面全体で受ける
     */
    public function test_moved_tables_use_the_common_pager(): void
    {
        $html = $this->get(route('ai.batches.create'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<p class="list-count">全 \d+<span class="num-unit">件</span></p>\s*<div class="list-table-scroll" data-list-scroll>.*?</div>\s*<nav class="list-pager"#s', $html);

        $matrix = File::get(resource_path('views/topics/partials/type-matrix.blade.php'));
        $this->assertStringContainsString("event.target.closest('.type-matrix > tbody > .expand-row')", $matrix);
        $this->assertStringNotContainsString("document.querySelectorAll('.type-matrix > tbody > .expand-row').forEach", $matrix);
    }
}
