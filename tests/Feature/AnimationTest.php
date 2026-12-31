<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ThemeService;
use App\Support\Animations;
use App\Support\MenuItems;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 画面「アニメーション」（ironman テーマのアニメーションの設定）と、動きを見比べる画面（D-198）。
 */
class AnimationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_menu_item_is_shown_only_for_ironman(): void
    {
        $labels = fn () => array_column(collect(MenuItems::groups())->firstWhere('key', 'setting')['links'], 'label');

        $this->assertNotContains('アニメーション', $labels());

        app(ThemeService::class)->select('ironman', null);

        // 「画面のテーマ」のすぐ下
        $this->assertSame(['画面のテーマ', 'アニメーション', 'ブログ', 'Google', 'OpenAI', '定期実行'], $labels());
    }

    public function test_index_lists_all_items_with_their_edit_popups(): void
    {
        app(ThemeService::class)->select('ironman', null);

        $response = $this->get(route('animations.index'))->assertOk()
            ->assertSee('全 16件', false)
            // ロード中の表示は、必ず開き終わってから出すため、設定に出さない
            ->assertDontSee('右パネルを開くときのロード中の表示')
            ->assertSee('全て動かす')->assertSee('全て止める')
            ->assertSee(route('reactor.compare'), false)
            // 列の名前は「有効 / 無効」「操作」（D-219-02）。有効 / 無効の値と、編集のポップアップの有効は、トグルボタン（D-219-01）
            ->assertSee('<th class="list-sortable list-col-toggle"><a href="#" data-animation-sort="enabled" title="押すと並べ替え（昇順 → 降順 → 解除）">有効 / 無効</a></th>', false)
            ->assertSee('<th class="list-col-actions">操作</th>', false)
            ->assertDontSee('<th>編集</th>', false)
            ->assertSee('<td data-dim data-cell="enabled" class="list-col-toggle"><span class="toggle-track', false)
            ->assertSee('<span class="visually-hidden" data-toggle-word>', false)
            ->assertSee('<input type="checkbox" class="toggle-input" role="switch" aria-label="有効" name="enabled"><span class="toggle-track" aria-hidden="true">', false);

        $this->assertCount(16, Animations::ITEMS);
        foreach (Animations::ITEMS as $key => $item) {
            $response->assertSee('data-animation-form="' . $key . '"', false);
            $this->assertContains($item['load'], Animations::LOADS);
            $this->assertArrayHasKey($item['scope'], Animations::SCOPES);
        }
        foreach (array_keys(Animations::SCREENS) as $screen) {
            $response->assertSee(route('animations.show', $screen), false);
        }
        // 一覧の順は、適用範囲の順（共通 → トップページ → パネル展開）
        $this->assertSame(array_keys(Animations::SCOPES), array_values(array_unique(array_column(Animations::ITEMS, 'scope'))));
    }

    public function test_only_a_note_is_shown_for_other_themes(): void
    {
        $this->get(route('animations.index'))->assertOk()
            ->assertSee('テーマ「ironman」を適用しているときだけ使えます')
            ->assertDontSee('animation-rows', false);
        $this->get(route('animations.show', 'drawer'))->assertRedirect(route('animations.index'));
        $this->get(route('animations.stage', ['drawer', 'hud']))->assertNotFound();
    }

    public function test_compare_screens_show_every_kind(): void
    {
        app(ThemeService::class)->select('ironman', null);

        foreach (Animations::SCREENS as $screen => $definition) {
            $response = $this->get(route('animations.show', $screen))->assertOk()
                ->assertSee($definition['title'])
                // 画面そのものの動きは止める
                ->assertSee('data-anim-fixed=', false);
            $types = array_keys(Animations::ITEMS[$screen]['types']);
            // 「右パネルに合わせる」は、独自の動きがないため並べない。「動かさない」は、画像の動きの画面だけ
            $this->assertSame(array_values(array_diff($types, ['sync'])), array_values(array_diff(array_keys($definition['kinds']), ['off'])), $screen);

            foreach (array_keys($definition['kinds']) as $kind) {
                [$name, $description] = Animations::kind($screen, $kind);
                $response->assertSee($name)->assertSee($description);
                $this->assertTrue(mb_check_encoding($description, 'UTF-8'));
                if (! isset($definition['view'])) {
                    continue;
                }
                $response->assertSee(route('animations.stage', [$screen, $kind]), false);
                if ($screen === 'score') {
                    // スコアの円グラフ（D-202）：4つの区分の円グラフの見本だけ（右パネルはない）
                    $this->get(route('animations.stage', [$screen, $kind]))->assertOk()
                        ->assertSee('data-stage ', false)
                        ->assertSee('score-gauge-x-' . ($kind === 'basic' ? 'led' : $kind), false)
                        ->assertSee('BEST PRACTICES')
                        ->assertDontSee('id="screen-drawer"', false);
                    continue;
                }
                $stage = $this->get(route('animations.stage', [$screen, $kind]))->assertOk()
                    ->assertSee('data-stage ', false)
                    ->assertSee('id="screen-drawer"', false)
                    ->assertSee(route('animations.stage', [$screen, $kind, 'list']), false);
                $screen === 'modal' ? $stage->assertSee('id="stage-modal"', false) : $stage->assertDontSee('id="stage-modal"', false);
            }
        }

        // 右パネルの中に開く見本の画面。何度も開くため、ブラウザに覚えさせる
        $this->get(route('animations.stage', ['drawer-nav', 'hud', 'list']))->assertOk()
            ->assertSee('data-stage-next', false)
            ->assertHeader('Cache-Control', 'max-age=3600, private');
        $this->get(route('animations.stage', ['drawer-nav', 'hud', 'detail']))->assertOk()->assertSee('見本の記事 1');

        $this->get(route('animations.stage', ['drawer', 'unknown']))->assertNotFound();
        $this->get(route('animations.stage', ['crew', 'bob']))->assertNotFound();
        $this->get(route('animations.stage', ['score', 'led', 'list']))->assertNotFound();
        $this->get('/animations/unknown')->assertNotFound();
    }

    public function test_theme_javascript_has_the_same_defaults_and_types(): void
    {
        $script = file_get_contents(public_path('themes/ironman/js/script.js'));

        $this->assertSame(1, preg_match('/const ANIMATION_DEFAULTS = \{(.*?)\};/s', $script, $defaults));
        preg_match_all("/'?([a-z-]+)'?: '([a-z]+)'/", $defaults[1], $pairs);
        $this->assertEquals(Animations::defaults(), array_combine($pairs[1], $pairs[2]));

        $this->assertSame(1, preg_match('/const ANIMATION_VALUES = \{(.*?)\};/s', $script, $values));
        preg_match_all("/'?([a-z-]+)'?: \[([^\]]*)\]/", $values[1], $lists, PREG_SET_ORDER);
        $actual = collect($lists)->mapWithKeys(fn (array $list) => [$list[1] => array_map(fn (string $value) => trim($value, " '"), explode(',', $list[2]))])->all();
        $expected = ['reactor' => ['always', 'when', 'off']];
        foreach (Animations::ITEMS as $key => $item) {
            if (isset($item['types']) && $key !== 'reactor') {
                $expected["{$key}-type"] = array_keys($item['types']);
            }
        }
        $this->assertEquals($expected, $actual);
    }

    public function test_stage_settings_move_only_the_compared_animation(): void
    {
        $stage = Animations::stage('drawer', 'hud');

        $this->assertSame('on', $stage['drawer']);
        $this->assertSame('hud', $stage['drawer-type']);
        $this->assertSame('off', $stage['reactor']);
        $this->assertSame('off', $stage['grid']);
        $this->assertSame('off', $stage['crew']);
        $this->assertSame('off', $stage['modal']);
        $this->assertNotContains('on', Animations::still());

        // ロード中の表示（D-201）：見比べる表示のほかは、何も動かさない（右パネルも開かない）
        $loading = Animations::stage('loading', 'reactor');
        $this->assertSame('on', $loading['loading']);
        $this->assertSame('reactor', $loading['loading-type']);
        $this->assertSame('off', $loading['drawer']);
        $this->assertSame('off', $loading['page']);
        $this->assertSame('ring', Animations::defaults()['loading-type']);

        // スコアの円グラフ（D-202）：見比べる種類のほかは、何も動かさない。初めは標準（今までの形）
        $score = Animations::stage('score', 'holo');
        $this->assertSame('on', $score['score']);
        $this->assertSame('holo', $score['score-type']);
        $this->assertSame('off', $score['drawer']);
        $this->assertSame('basic', Animations::defaults()['score-type']);
    }
}
