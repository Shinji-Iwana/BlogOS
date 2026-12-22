<?php

namespace Tests\Feature;

use App\Services\ThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 点数の円グラフ（partials/score-gauge）の種類ごとの部品（D-202）。
 * ironman のときだけ、画面「アニメーション」の「スコアの円グラフ」で選べる種類の部品を置く。
 */
class ScoreGaugeTest extends TestCase
{
    use RefreshDatabase;

    public function test_ironman_has_the_parts_of_every_type(): void
    {
        app(ThemeService::class)->select('ironman', null);

        $html = view('partials.score-gauge', ['score' => 72.0, 'grades' => [[90, 'good', '良好'], [50, 'mid', '改善が必要'], [-INF, 'bad', '不良']], 'decimals' => 0, 'english' => 'PERFORMANCE'])->render();

        foreach (['circuit', 'holo', 'aim', 'led', 'data'] as $type) {
            $this->assertStringContainsString('score-gauge-x-' . $type, $html, $type);
        }
        // LED：40個のうち、点数の分（72点なら29個）だけ点ける。最後のランプは点滅
        $this->assertSame(40, substr_count($html, 'class="score-gauge-cell'));
        $this->assertSame(29, substr_count($html, ' is-on'));
        $this->assertSame(1, substr_count($html, ' is-last'));
        // 数字の数え上げ・状態の英字・データの輪の文字
        $this->assertStringContainsString('data-value="72"', $html);
        $this->assertStringContainsString('>FAIR<', $html);
        $this->assertStringContainsString('PERFORMANCE ◆ SCORE 72 ◆ FAIR', $html);
        $this->assertStringContainsString('0x48', $html);
        $this->assertStringContainsString('改善が必要', $html);
    }

    public function test_other_themes_keep_the_plain_gauge(): void
    {
        $html = view('partials.score-gauge', ['score' => 72.0])->render();

        $this->assertStringContainsString('score-gauge-arc', $html);
        $this->assertStringNotContainsString('score-gauge-x', $html);
        $this->assertStringNotContainsString('score-gauge-english', $html);
        $this->assertStringNotContainsString('data-value', $html);
    }

    public function test_a_gauge_without_score_has_no_count_up(): void
    {
        app(ThemeService::class)->select('ironman', null);

        $html = view('partials.score-gauge', ['score' => null, 'noneLabel' => '未測定'])->render();

        $this->assertStringNotContainsString('data-value', $html);
        $this->assertStringNotContainsString(' is-on', $html);
        $this->assertStringContainsString('NO DATA', $html);
        $this->assertStringContainsString('未測定', $html);
    }
}
