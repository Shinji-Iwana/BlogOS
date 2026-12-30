<?php

namespace Tests\Feature\Ai;

use App\Models\User;
use App\Services\Dashboard\AiCrewService;
use App\Support\AiCrewCatalog;
use App\Support\MenuItems;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 画面「AI稼働状況」（一覧・役の詳細・実行元の詳細仕様。D-169-01）
 */
class AiCrewCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_list_shows_all_members_with_image_and_state(): void
    {
        $response = $this->get(route('ai.crew.index'))->assertOk()
            ->assertSee('<h1>AI稼働状況 ', false)
            ->assertSee('<span class="panel-title-text">一覧</span>', false)
            // 一覧パネルだけ（条件・履歴パネルと、題名の行のアイコンはなし）
            ->assertDontSee('list-filter-panel', false)
            ->assertDontSee('panel-title-icons', false)
            ->assertSee('<p class="list-count">全 9<span class="num-unit">件</span></p>', false)
            ->assertSee('全 9<span class="num-unit">件</span> を表示', false)
            ->assertSee('<strong aria-current="page">1</strong>', false);

        // 8つの役の、動いているときの画像と状態。押すと役の詳細を開く
        $states = array_column(AiCrewService::MEMBERS, 'doing');
        $this->assertSame(['立案中', '執筆中', '検閲中', '採点中', '調査中', '作図中', '同期中', '会話中'], $states);
        // 最後に、どの役も動いていないときの休憩中（D-169-02）
        $response->assertSeeInOrder([...$states, '休憩中']);
        foreach ([...array_keys(AiCrewService::MEMBERS), 'rest'] as $key) {
            $response->assertSee('themes/ironman/images/crew/' . $key . '.png', false)
                ->assertSee('href="' . route('ai.crew.show', ['member' => $key]) . '"', false);
        }
    }

    public function test_rest_shows_image_without_sources(): void
    {
        $this->get(route('ai.crew.show', ['member' => 'rest']))->assertOk()
            ->assertSee('<h1>AI稼働状況：休憩中</h1>', false)
            ->assertSee('themes/ironman/images/crew/rest.png', false)
            ->assertSee('<p class="list-count">全 0<span class="num-unit">件</span></p>', false)
            ->assertSee('ありません（どの役も、動いていないときはこの画像になります）。')
            ->assertSee('<strong aria-current="page">1</strong>', false);

        $this->get('/ai/crew/rest/topic_planning')->assertNotFound();
    }

    public function test_member_shows_image_and_sources(): void
    {
        $this->get(route('ai.crew.show', ['member' => 'plan']))->assertOk()
            ->assertSee('<h1>AI稼働状況：立案中</h1>', false)
            ->assertSee('<a href="' . route('ai.crew.index') . '">AI稼働状況</a>', false)
            ->assertSeeInOrder(['<span class="panel-title-text">画像</span>', 'themes/ironman/images/crew/plan.png', '<span class="panel-title-text">実行元</span>'], false)
            ->assertSee('<p class="list-count">全 4<span class="num-unit">件</span></p>', false)
            ->assertSeeInOrder(['<th>実行モード</th>', '<th>どこから実行するか</th>', '<th>詳細</th>'], false)
            // 実行モードと「詳細」は、詳細仕様を開く
            ->assertSee('<a href="' . route('ai.crew.source', ['member' => 'plan', 'source' => 'topic_planning']) . '">記事の企画</a>', false)
            ->assertSee('class="btn-secondary panel-icon-link crew-source-detail">詳細</a>', false)
            ->assertSeeInOrder(['記事の企画', 'SEO分析', '構成作成', '管理情報の案'])
            ->assertSee('<strong aria-current="page">1</strong>', false);

        // AI を使わない役（同期・会話）も、実行元を出す
        $this->get(route('ai.crew.show', ['member' => 'sync']))->assertOk()->assertSee('WordPressとの同期');
        $this->get(route('ai.crew.show', ['member' => 'talk']))->assertOk()->assertSee('音声の会話（判断）');

        $this->get('/ai/crew/unknown')->assertNotFound();
    }

    public function test_source_detail_reads_the_template(): void
    {
        $template = str_replace("\r\n", "\n", file_get_contents(resource_path('ai/templates/topic_planning.md')));
        preg_match('/\*\*テンプレートバージョン:\*\*\s*([0-9.]+)/u', $template, $version);

        $this->get(route('ai.crew.source', ['member' => 'plan', 'source' => 'topic_planning']))->assertOk()
            ->assertSee('<h1>AI稼働状況：立案中：詳細仕様</h1>', false)
            ->assertSee('<span class="panel-title-text">詳細</span>', false)
            ->assertSee('<tr><th>実行モード</th><td>記事の企画</td></tr>', false)
            ->assertSee('resources/ai/templates/topic_planning.md（バージョン ' . $version[1] . '）')
            // 役割の文は、指示文の先頭の1文をファイルから読む
            ->assertSee('あなたは、ブログ「{{blog_name}}」（{{blog_home}}）の編集長です。')
            ->assertSee('改修の案（役割）')
            ->assertSee('技術ブログのコンテンツ戦略を担う編集長')
            // テンプレートの中身（折りたたみ）
            ->assertSee('<details class="crew-template">', false)
            ->assertSee(e($template), false);

        // テンプレートを使わない実行元
        $this->get(route('ai.crew.source', ['member' => 'talk', 'source' => 'voice_chat']))->assertOk()
            ->assertSee('<h1>AI稼働状況：会話中：詳細仕様</h1>', false)
            ->assertSee('なし（テンプレートを使わない）')
            ->assertSee('音声アシスタント「ジャービス」');

        // 役が受け持たない実行元は開かない
        $this->get('/ai/crew/plan/revision')->assertNotFound();
    }

    public function test_every_ai_mode_of_the_crew_has_a_source(): void
    {
        // 稼働状況の役が受け持つ実行モードは、全て実行元に出す（実行モードを足したときの漏れを防ぐ）
        foreach (AiCrewService::MEMBERS as $key => $member) {
            $modes = array_filter(array_column(AiCrewCatalog::SOURCES[$key], 'mode'));
            foreach ($member['modes'] as $mode) {
                if ($mode->value === 'image_generation') {
                    $this->assertContains('image_generation', array_column(AiCrewCatalog::SOURCES[$key], 'key'));

                    continue;
                }
                $this->assertContains($mode->value, $modes, "{$key} の実行元に {$mode->value} がありません");
            }
            foreach (AiCrewCatalog::sources($key) as $source) {
                $this->get(route('ai.crew.source', ['member' => $key, 'source' => $source['key']]))->assertOk();
            }
        }
    }

    public function test_menu_system_has_ai_crew(): void
    {
        // メニューの「管理」から開く（ブログを選んでいなくても出す）
        foreach ([true, false] as $hasBlog) {
            $system = collect(MenuItems::groups($hasBlog))->firstWhere('key', 'system');
            $this->assertContains('AI稼働状況', array_column($system['links'], 'label'));
        }
    }
}
