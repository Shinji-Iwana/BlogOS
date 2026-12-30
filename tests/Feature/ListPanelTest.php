<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * 一覧のパネル（D-142-01。docs/BLOGOS_UI.md 3-8）：ページ送りをする一覧は、表示件数の行・一覧・ページ送りと合わせてパネルに入れる。
 */
class ListPanelTest extends TestCase
{
    use RefreshDatabase;

    /**
     * まだパネルに入れていない一覧（利用者が確かめて決めるまでの例外。D-142-01）。画面のファイル => 数
     */
    private const NOT_YET = [
        'articles/management-suggestions/index.blade.php' => 1, // 管理情報の案の確認
        'drafts/edit.blade.php'                            => 1, // 編集案の画面の画像の一覧
        'drafts/link-switch.blade.php'                     => 1, // リンクの切り替え
        'materials/detected.blade.php'                     => 1, // 既存の記事のリンクから教材を登録する
        'materials/index.blade.php'                        => 1, // 教材一覧の「カテゴリごとの、記事で紹介に使える教材の数」（閉じた欄の中）
    ];

    /**
     * 「一覧」のパネルに入れた画面（D-141-02・D-142-01・D-146-02）
     */
    private const LIST_PANELS = [
        // 記事の実績と次にやること・タイトル・メタディスクリプションの改善の候補は、共通の表（partials/list/sortable-table。全○件・見出しでの並べ替え）にした（D-193-04・D-193-07）
        // 教材一覧は、共通の一覧パネルと同じ並び（検索条件・全○件・ページ送り）にした（D-171-02）
        // 画面「画像」も、共通の一覧パネルと同じ並びにした（D-174-03）
    ];

    /**
     * 表示項目の設定をする一覧（共通の一覧のパネル partials/list/list-panel。表示件数の行の代わりに「全○件」。D-153）
     */
    private const SETTING_LISTS = [
        'categories/index.blade.php',
        // DB確認の一覧（D-153-10）
        'database/blogos-db/index.blade.php',
        'database/wordpress-db/index.blade.php',
        // 履歴の画面など（D-153-11）
        'auth/login-histories/index.blade.php',
        'wordpress/sync-runs/index.blade.php',
        'google/fetch-runs.blade.php',
        'pagespeed/runs.blade.php',
        'scheduled-tasks/runs.blade.php',
        'notices/index.blade.php',
        'ai/generations/index.blade.php',
        'ai/batches/index.blade.php',
        'ai/prices/history.blade.php',
        'blogs/index.blade.php',
        'blogs/histories.blade.php',
        // 投稿一覧・固定ページ一覧・編集案一覧・WordPress反映履歴一覧（D-153-15）
        'articles/index.blade.php',
        'drafts/index.blade.php',
        'push-operations/index.blade.php',
        // カテゴリ詳細の関連記事・子カテゴリ案一覧（D-154-02・D-154-03）
        'categories/show.blade.php',
        'categories/suggestions/index.blade.php',
        // アフィリエイト提携先一覧（表示するだけ。D-160-01）
        'materials/programs/index.blade.php',
        // アフィリエイト提携先詳細の教材・記事（投稿）・記事（固定ページ）（D-160-03）
        'materials/programs/show.blade.php',
        // タグ一覧・タグ詳細の関連記事（D-161-01）
        'tags/index.blade.php',
        'tags/show.blade.php',
        // カテゴリごとのアイキャッチ（D-186-01）
        'images/eyecatches.blade.php',
    ];

    /**
     * 表示件数の行（partials/history-count）と、共通の一覧の形の「全○件」（list-count・partials/list/count。D-216-01・D-217-04）は、パネルの中に置く
     * （共通の部品 partials/list/* の中の「全○件」は、部品を置く画面の側で見る）
     */
    public function test_every_list_is_in_a_panel(): void
    {
        $outside = [];
        $titled = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            if (str_starts_with($relative, 'partials/list/')) {
                continue;
            }
            $source = $file->getContents();
            preg_match_all("/@include\\('partials\\.history-count'|<p class=\"list-count\">|@include\\('partials\\.list\\.count'/", $source, $marks, PREG_OFFSET_CAPTURE);
            foreach ($marks[0] as [, $at]) {
                $before = substr($source, 0, $at);
                if (! $this->insidePanel($before)) {
                    $outside[$relative] = ($outside[$relative] ?? 0) + 1;
                } elseif (preg_match("/@include\('partials\.panel-title', \['title' => '一覧'[^\n]*(?:\n[^\n]*){1,9}$/u", $before)) {
                    $titled[] = $relative;
                }
            }
        }

        ksort($outside);
        $expected = self::NOT_YET;
        ksort($expected);
        $this->assertSame($expected, $outside, 'パネルの外の一覧');

        // 「一覧」のパネルの題名の行の下に、表示件数の行がある（間には、絞り込み条件の表だけを置ける。D-145-01）
        $this->assertSame(self::LIST_PANELS, array_values(array_unique(array_intersect(self::LIST_PANELS, $titled))));
    }

    /**
     * 表示項目の設定をする一覧は、共通の一覧のパネル（partials/list/list-panel）を使い、表示件数の行（partials/history-count）は使わない（D-153）
     */
    public function test_setting_lists_use_the_common_list_panel(): void
    {
        foreach (self::SETTING_LISTS as $relative) {
            $source = File::get(resource_path("views/{$relative}"));
            $this->assertStringContainsString("@include('partials.list.list-panel'", $source, $relative);
            $this->assertStringNotContainsString("@include('partials.history-count'", $source, $relative);
        }
    }

    /**
     * 投稿一覧・固定ページ一覧・編集案一覧・WordPress反映履歴一覧は、共通の一覧パネルで出し、変更履歴のテーブルのある一覧は、その下に履歴パネルを出す（D-153-12・D-153-15）
     */
    public function test_list_panels_are_rendered(): void
    {
        $this->actingAs(User::factory()->create());
        Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);

        foreach ([
            'list-drafts'          => [route('drafts.index'), true],
            'list-push-operations' => [route('push-operations.index'), false],
            'list-articles-posts'  => [route('articles.index', ['type' => 'posts']), true],
            'list-articles-pages'  => [route('articles.index', ['type' => 'pages']), true],
            'list-category-suggestions' => [route('categories.suggestions.index'), false],
        ] as $dom => [$url, $history]) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('<section class="panel list-panel" id="' . $dom . '-panel">', $html, $url);
            $this->assertStringNotContainsString('<p>表示件数：', $html, $url);
            $history
                ? $this->assertStringContainsString('<section class="panel list-panel" id="' . $dom . '-histories-panel">', $html, $url)
                : $this->assertStringNotContainsString('-histories-panel', $html, $url);
        }
    }

    /**
     * $before の終わりの位置が、class="panel" の要素の中か
     */
    private function insidePanel(string $before): bool
    {
        preg_match_all('#<(section|div|form|details)\b[^>]*>|</(section|div|form|details)>#', $before, $tags, PREG_SET_ORDER);
        $stack = [];
        foreach ($tags as $tag) {
            if (! empty($tag[1])) {
                $stack[] = [$tag[1], (bool) preg_match('/class="[^"]*\bpanel\b/', $tag[0])];

                continue;
            }
            for ($i = count($stack) - 1; $i >= 0; $i--) {
                if ($stack[$i][0] === $tag[2]) {
                    array_splice($stack, $i);
                    break;
                }
            }
        }

        return in_array(true, array_column($stack, 1), true);
    }
}
