<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\User;
use App\Models\WordPressComponent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * WordPress情報・XServer情報・PageSpeed Insights情報のパネルの表（D-177-01）：
 * 共通の一覧パネルと同じ見た目（全○件 → 15行でスクロールする表 → 全○件を表示とページ送り）。見出しで並べ替え、最初の並びは見出しに ↑ ↓
 */
class SortableTablesTest extends TestCase
{
    use RefreshDatabase;

    private function sortedHead(string $heading, string $arrow): string
    {
        return '>' . $heading . '<span class="list-sort-icon" aria-label="' . ($arrow === '↑' ? '昇順' : '降順') . '">' . $arrow . '</span></a></th>';
    }

    public function test_wordpress_info_tables(): void
    {
        $this->actingAs(User::factory()->create());
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        foreach (['Yoast SEO' => '25.1', 'Akismet' => '5.3', 'Jetpack' => '13.9'] as $name => $version) {
            WordPressComponent::create(['blog_id' => $blog->id, 'type' => 'plugin', 'slug' => strtolower(str_replace(' ', '-', $name)), 'name' => $name, 'status' => 'active', 'installed_version' => $version, 'checked_at' => now()]);
        }

        $html = $this->get(route('wordpress-updates.index'))->assertOk()
            // 以前の「表示件数：○件（名前の順）」はなくした
            ->assertDontSee('表示件数：')
            ->assertSeeInOrder(['<h2>プラグイン</h2>', '<p class="list-count">全 3<span class="num-unit">件</span></p>', 'data-list-scroll', $this->sortedHead('名前', '↑'), 'Akismet', 'Jetpack', 'Yoast SEO', '全 3<span class="num-unit">件</span> を表示', '« 前へ'], false)
            // 0件の表も同じ形（WordPress 本体・テーマ）
            ->assertSeeInOrder(['<h2>テーマ</h2>', '<p class="list-count">全 0<span class="num-unit">件</span></p>', 'ありません。', '全 0<span class="num-unit">件</span> を表示'], false)
            // パネル「API」も同じ形。最初は決まった並び（名前に ↑）
            ->assertSeeInOrder(['<h2>API</h2>', '<p class="list-count">全 12<span class="num-unit">件</span></p>', $this->sortedHead('名前', '↑'), 'API Root', 'Settings', '全 12<span class="num-unit">件</span> を表示'], false)
            ->assertSee('js/list-settings.js', false)
            ->getContent();
        $this->assertSame(1, substr_count($html, 'js/list-settings.js'));

        // 見出し「インストール中」で降順（数の並び：25.1 → 13.9 → 5.3）
        $this->get(route('wordpress-updates.index', ['plugin_sort' => 'installed', 'plugin_dir' => 'desc']))->assertOk()
            ->assertSeeInOrder(['<h2>プラグイン</h2>', $this->sortedHead('インストール中', '↓'), 'Yoast SEO', 'Jetpack', 'Akismet', '<h2>テーマ</h2>'], false);
        // API の名前の降順は、決まった並びの逆
        $this->get(route('wordpress-updates.index', ['endpoints_sort' => 'name', 'endpoints_dir' => 'desc']))->assertOk()
            ->assertSeeInOrder(['<h2>API</h2>', $this->sortedHead('名前', '↓'), 'サイト内検索', 'タクソノミー', 'API Root'], false);
    }

    public function test_server_info_tables(): void
    {
        $this->actingAs(User::factory()->create());
        \App\Models\Backup::create(['name' => '2026-11', 'status' => 'succeeded', 'files' => [], 'total_bytes' => 10, 'started_at' => now()->subMonth(), 'finished_at' => now()->subMonth()]);
        \App\Models\Backup::create(['name' => '2026-12', 'status' => 'succeeded', 'files' => [], 'total_bytes' => 20, 'started_at' => now(), 'finished_at' => now()]);

        // （DB の「テーブルごとの件数と容量」は、今回の対象外のため表示件数の行のまま）
        $this->get(route('server.index'))->assertOk()
            // サーバー環境の点検（0件）・バックアップ（作った日時の新しい順）・ファイル。古い記録の削除は、定期実行「古い記録の削除」の詳細に移した（D-188-04）
            ->assertSeeInOrder(['<h2>環境点検', '<p class="list-count">全 0<span class="num-unit">件</span></p>', $this->sortedHead('対象', '↑'), 'まだ点検していません。', '全 0<span class="num-unit">件</span> を表示'], false)
            ->assertSeeInOrder(['バックアップ', '次回の作成：', '<p class="list-count">全 2<span class="num-unit">件</span></p>', $this->sortedHead('作った日時', '↓'), '20<span class="num-unit">B</span>', '10<span class="num-unit">B</span>', '全 2<span class="num-unit">件</span> を表示'], false)
            ->assertSeeInOrder(['<h2>ファイル', '<p class="list-count">全', $this->sortedHead('フォルダ', '↑'), 'ログ', '件</span> を表示'], false)
            ->assertDontSee('今削除の対象');
        $this->get(route('scheduled-tasks.show', ['key' => 'model:prune']))->assertOk()
            ->assertSeeInOrder(['<span class="panel-title-text">詳細</span>', '<h2>古い記録の削除', '<p class="list-count">全', $this->sortedHead('記録', '↑'), '今削除の対象', '件</span> を表示'], false);

        // バックアップを合計の昇順に
        $this->get(route('server.index', ['backups_sort' => 'total', 'backups_dir' => 'asc']))->assertOk()
            ->assertSeeInOrder(['バックアップ', $this->sortedHead('合計', '↑'), '10<span class="num-unit">B</span>', '20<span class="num-unit">B</span>', '<h2>ファイル'], false);
    }
}
