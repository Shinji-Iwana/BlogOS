<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\ThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 画面のテーマの切り替え（D-49）。
 */
class ThemeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_blank_is_used_until_a_theme_is_selected(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee('/themes/blank/css/style.css', false)
            ->assertSee('class="theme-blank"', false)
            ->assertDontSee('reactor-core', false);

        $this->get(route('scheduled-tasks.runs'))->assertOk()->assertSee('画面のテーマ')->assertSee('ironman')->assertDontSee('（制作中）');
    }

    public function test_switching_to_ironman_overrides_only_its_own_views(): void
    {
        // テーマ切替ポップアップは全画面にあるため、開いていた画面に戻る（D-57）
        $this->from(route('scheduled-tasks.runs'))->put(route('settings.theme.update'), ['theme' => 'ironman'])->assertRedirect(route('scheduled-tasks.runs'));
        $this->assertSame('ironman', SystemSetting::value(ThemeService::SETTING_KEY));

        // トップページは ironman の画面（アークリアクター＋共通の中身）
        $this->get(route('home'))->assertOk()
            ->assertSee('/themes/ironman/css/tokens.css?v=', false)
            ->assertDontSee('/themes/ironman/css/style.css', false)
            ->assertSee('class="theme-ironman"', false)
            ->assertSee('reactor-core', false)
            // アークリアクターは重ねた SVG に分け、回転・脈打ちは SVG そのものに付ける（D-73-01）
            ->assertSee('<svg class="reactor-layer reactor-hud reactor-hud-a"', false)
            ->assertSee('<svg class="reactor-layer reactor-coil-spark-a"', false)
            ->assertSee('<svg class="reactor-layer reactor-center"', false)
            // アニメーションの設定は、画面「アニメーション」に移した（D-198）。画面のテーマのポップアップには出さない
            ->assertDontSee('animation-settings', false)
            ->assertSee(route('animations.index'), false)
            ->assertSee('ブログを登録する');

        // 上書きしていない画面は共通の画面のまま、CSS だけ ironman
        $this->get(route('scheduled-tasks.runs'))->assertOk()->assertSee('/themes/ironman/css/components/table.css?v=', false)->assertSee('画面のテーマ');
    }

    public function test_login_page_uses_the_selected_theme(): void
    {
        auth()->logout();

        $this->get(route('login'))->assertOk()
            ->assertSee('class="theme-blank page-guest"', false)
            ->assertSee('/css/blogos.css', false)
            ->assertDontSee('reactor-svg', false);

        app(ThemeService::class)->select('ironman', null);

        // ironman はアークリアクターと BlogOS の名前を加えたログイン画面（themes/ironman/auth/login）
        $this->get(route('login'))->assertOk()
            ->assertSee('/themes/ironman/css/components/login.css', false)
            ->assertSee('reactor-svg', false)
            ->assertSee('SYSTEM ACCESS')
            ->assertSee('name="password"', false);
    }

    /**
     * パネルの題名の「英字＋日本語」は、トップページのパネル・右のパネル（SCREEN）・ヘッダーのメニューだけ。
     * ページ内のパネルの題名は日本語だけ（英字の札 data-code を付けない。D-117-01）
     */
    public function test_only_top_panels_drawer_and_menu_have_english_codes(): void
    {
        $views = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS));
        $withCode = [];
        foreach ($views as $file) {
            if (str_ends_with($file->getFilename(), '.blade.php') && str_contains(file_get_contents($file->getPathname()), 'data-code=')) {
                $withCode[] = str_replace(resource_path('views') . DIRECTORY_SEPARATOR, '', $file->getPathname());
            }
        }
        $this->assertSame([], $withCode, 'ページ内のパネルに英字の札（data-code）があります。題名は日本語だけにしてください。');
        $this->assertStringNotContainsString('attr(data-code)', file_get_contents(public_path('themes/ironman/css/components/panel.css')));

        // 英字＋日本語のまま：トップページのパネル・右のパネル・メニュー
        app(ThemeService::class)->select('ironman', null);
        $this->actingAs(\App\Models\User::factory()->create());
        \App\Models\Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $this->get(route('home'))->assertOk()
            ->assertSee('<span class="hud-panel-code">SYNC</span>', false)
            ->assertSee('<span class="screen-drawer-code">SCREEN</span>', false)
            // 「管理」（SYSTEM）は、トップページの入口のパネルからメニューバーに移した（D-167-01）
            ->assertSee('<span class="site-menu-code">SYSTEM</span>', false);
    }

    public function test_error_pages_and_site_search_use_the_theme(): void
    {
        app(ThemeService::class)->select('ironman', null);

        // エラーの画面（ログイン前の枠。400番台は BlogOS が添えた理由も出す）
        $this->get('/no-such-page')->assertNotFound()
            ->assertSee('/themes/ironman/css/tokens.css', false)
            // パネルの題名は日本語だけ。エラーの番号は題名の後ろに出す（D-117-01）
            ->assertSee('<h2>ページが見つかりません（404）</h2>', false)
            ->assertDontSee('ERROR 404', false);

        // ブログを選んでいないときのサイト内検索（API確認画面。D-115-01）：abort(404, 'ブログが選択されていません。')
        $this->get(route('wp-api.resources.index', ['resource' => 'search']))->assertNotFound()
            ->assertSee('ブログが選択されていません。')
            ->assertSee('トップページへ');
    }

    public function test_menu_groups_are_in_the_order_set_by_the_user(): void
    {
        // 履歴・設定の中の順（D-63-26）
        $groups = collect(\App\Support\MenuItems::GROUPS)->keyBy('key');
        $this->assertSame(['アクティビティログ', 'ログイン履歴', 'ブログ情報の同期履歴', 'WordPressとの同期履歴', 'WordPress反映履歴', 'Googleとの同期履歴', 'PageSpeed Insightsとの同期履歴', 'OpenAI API料金表との同期履歴', 'AI実行履歴', 'AIまとめて実行履歴', '定期実行履歴'], array_column($groups['history']['links'], 'label'));
        // アニメーションは ironman のときだけ出す（D-198）。「即時実行」はなくし、「定期実行」は画面「定期実行」を開く（D-180-01・D-180-02）
        $this->assertSame(['画面のテーマ', 'アニメーション', 'ブログ', 'Google', 'OpenAI', '定期実行'], array_column($groups['setting']['links'], 'label'));

        // 種類の並び：トップページの入口のパネルを、メニューバーの前に移した（D-167-01）
        // 「AI」はなくした（D-189-04。中の項目は、投稿一覧のボタン・設定 → OpenAI に移した。画面「AIの設定」はなくした）
        $this->assertSame(['記事', '収益', '画像', '分析', '管理', '履歴', '設定', '情報'], array_column(\App\Support\MenuItems::groups(true), 'label'));
        // 設定 → OpenAI：AIの費用と残高（ブログを選んでいるときだけ）・音声操作の順（D-189-04）
        $openAi = fn (bool $blog) => collect(collect(\App\Support\MenuItems::groups($blog))->firstWhere('key', 'setting')['links'])->firstWhere('label', 'OpenAI')['children'];
        $this->assertSame(['AIの費用と残高', '音声操作'], array_column($openAi(true), 'label'));
        $this->assertSame(route('ai.credits.index'), $openAi(true)[0]['url']);
        $this->assertSame(['音声操作'], array_column($openAi(false), 'label'));
        // ブログを選んでいないときは、ブログが要らない項目だけ（空の種類は出さない）
        $this->assertSame(['管理', '履歴', '設定', '情報'], array_column(\App\Support\MenuItems::groups(false), 'label'));
    }

    public function test_dashboard_links_moved_to_the_menu_bar(): void
    {
        // トップページの入口のパネルは、ヘッダーのメニューバーに移した（D-167-01）。並びは横にスクロールする（D-167-02）
        app(ThemeService::class)->select('ironman', null);
        \App\Models\Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $html = $this->get(route('home'))->assertOk()
            ->assertDontSee('hud-link-panel', false)
            ->assertDontSee('class="hud-links"', false)
            ->assertSee('<div class="site-menu-scroll">', false)
            ->getContent();
        $this->assertMatchesRegularExpression('/ARTICLES<\/span>\s*<span class="site-menu-label">記事<\/span>.*?href="' . preg_quote(route('articles.index', ['type' => 'posts']), '/') . '"\s*>投稿<\/a>.*?REVENUE<\/span>.*?IMAGES<\/span>.*?ANALYTICS<\/span>.*?SYSTEM<\/span>\s*<span class="site-menu-label">管理<\/span>.*?HISTORY<\/span>.*?SETTING<\/span>.*?INFO<\/span>/s', $html);
        $this->assertStringNotContainsString('<span class="site-menu-code">AI</span>', $html);
        // ほかの画面のメニューバーにも出る
        $this->get(route('scheduled-tasks.runs'))->assertOk()->assertSee('<span class="site-menu-label">記事</span>', false);
        // 開いた項目は、スクロールの枠で切れないよう画面に対して置く（スマホで開かなかった不具合。D-168-03）
        $this->assertMatchesRegularExpression('/\.site-menu-group > \.site-menu-links \{\s*position: fixed;/', file_get_contents(public_path('css/blogos.css')));
    }

    public function test_menu_bar_links_to_theme_setting_on_every_page(): void
    {
        // ヘッダーの下のメニューバー（D-56）：どの画面からでも「画面のテーマ」へ
        foreach ([route('scheduled-tasks.runs'), route('scheduled-tasks.runs')] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('class="site-menu"', false)
                // ヘッダーの右端の今の日時（日本時間。ironman テーマで表示する）
                ->assertSee('<span class="site-clock-label">SYSTEM TIME</span>', false)
                ->assertSee('SETTING')
                // 押すとテーマ切替ポップアップを開く（D-57）
                ->assertSee('data-modal-open="theme-switch-modal"', false)
                ->assertSee('id="theme-switch-modal"', false);
        }
        // 画面「設定」はなくした（D-63-23）。トップページの入口の「管理」にも出さない
        $this->get('/settings')->assertNotFound();
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('settings'));
        $this->assertNotContains('settings', array_column(array_merge(...array_column(\App\Support\DashboardLinks::GROUPS, 'links')), 'route'));

        // 「設定」の左に「履歴」。その中の「WordPressとの同期」で、同期の履歴の画面を開く（D-69）
        $html = $this->get(route('scheduled-tasks.runs'))->getContent();
        $this->assertMatchesRegularExpression('/HISTORY<\/span>\s*<span class="site-menu-label">履歴<\/span>.*?href="' . preg_quote(route('wordpress.sync-runs.index'), '/') . '"\s*>WordPressとの同期履歴<\/a>.*?SETTING<\/span>/s', $html);
        // 「設定」の右に「情報」。その中の「WordPress情報」で、WordPress情報の画面を開く（D-63-11・D-63-15）
        $this->assertMatchesRegularExpression('/SETTING<\/span>.*?INFO<\/span>\s*<span class="site-menu-label">情報<\/span>.*?href="' . preg_quote(route('wordpress-updates.index'), '/') . '"\s*>WordPress情報<\/a>\s*<\/li>\s*<li><a href="' . preg_quote(route('ai.prices.index'), '/') . '"\s*>OpenAI API料金表情報<\/a>/s', $html);
        // 「WordPress API情報」の画面とメニューはなくした（API確認画面は WordPress情報のパネル「API」から開く。D-176-01）
        $this->assertStringNotContainsString('WordPress API情報', $html);
        // 「PageSpeed Insights情報」は、「情報」ではなく「管理」の「AI稼働状況」の下（D-179-03）
        $menu = explode('<main', $html, 2)[0];
        $this->assertMatchesRegularExpression('/SYSTEM<\/span>.*?>AI稼働状況<\/a>\s*<\/li>\s*<li><a href="' . preg_quote(route('pagespeed.index'), '/') . '"\s*>PageSpeed Insights情報<\/a>.*?HISTORY<\/span>/s', $menu);
        $this->assertDoesNotMatchRegularExpression('/INFO<\/span>.*?PageSpeed Insights情報/s', $menu);
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('wp-api.home'));
        $this->get('/wordpress-api')->assertNotFound();
        \App\Models\Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $this->get(route('wordpress.sync-runs.index'))->assertOk()->assertSee('<h1>WordPressとの同期履歴 <span class="tip"', false);
        $this->get(route('wordpress-updates.index'))->assertOk()->assertSee('<h1>WordPress情報 <span class="tip"', false)->assertSee('<h2>WordPress 本体</h2>', false)->assertSee('<h2>プラグイン</h2>', false)->assertSee('<h2>テーマ</h2>', false);
        // WordPress情報の一番下のパネル「API」：対象のブログ（2列の表。D-179-01）と、API確認画面の名前（リンク）とパスの2列の表（D-176-01）
        $this->get(route('wordpress-updates.index'))->assertOk()
            ->assertSeeInOrder(['<h2>テーマ</h2>', '<section class="panel" id="api">', '<h2>API</h2>', '<tr><th>対象のブログ</th><td>Example Blog（', '>名前<span class="list-sort-icon" aria-label="昇順">↑</span></a></th>', '>パス</a></th>',
                '<td data-label="名前"><a href="' . route('wp-api.resources.index', 'root') . '">API Root</a></td>', '<td data-label="パス">/wp-json/</td>'], false);

        // トップページの「管理」には、WordPress情報・定期実行履歴の入口を出さない（メニューから開く。D-63-11）
        $routes = array_column(array_merge(...array_column(\App\Support\DashboardLinks::GROUPS, 'links')), 'route');
        $this->assertNotContains('wordpress-updates.index', $routes);
        $this->assertNotContains('scheduled-tasks.runs', $routes);
        $this->assertNotContains('wp-api.home', $routes);
    }

    /**
     * 日付・日時・時刻の欄の HUD のカレンダーは、ironman だけ（D-200）。欄そのもの（種類・名前）は変えない
     */
    public function test_date_picker_is_loaded_only_in_ironman(): void
    {
        $this->get(route('activities.index'))->assertOk()
            ->assertSee('type="date" name="from"', false)
            ->assertDontSee('components/date-picker.css', false);

        app(ThemeService::class)->select('ironman', null);

        $this->get(route('activities.index'))->assertOk()
            ->assertSee('type="date" name="from"', false)
            ->assertSee('/themes/ironman/css/components/date-picker.css?v=', false);
        $this->assertStringContainsString('function startDatePicker()', file_get_contents(public_path('themes/ironman/js/script.js')));
    }

    public function test_unknown_theme_is_rejected_and_falls_back_to_default(): void
    {
        $this->put(route('settings.theme.update'), ['theme' => 'unknown'])->assertSessionHasErrors('theme');

        // 登録から消えたテーマが保存されていても、既定のテーマで表示する
        SystemSetting::put(ThemeService::SETTING_KEY, 'removed');
        $this->assertSame('blank', app(ThemeService::class)->current());
    }
}
