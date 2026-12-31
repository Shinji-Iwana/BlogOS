<?php

namespace Tests\Unit;

use App\Support\NumUnit;
use PHPUnit\Framework\TestCase;

/**
 * 数字と単位（D-217-01・D-217-02・D-220-02）：文の中の数字の単位も小さくし、容量は「値＋単位」（間に空白を入れない）で書く
 */
class NumUnitTest extends TestCase
{
    public function test_units_next_to_numbers_are_wrapped(): void
    {
        $u = fn (string $unit) => '<span class="num-unit">' . $unit . '</span>';
        // AdSense の増減（▲ +¥12（+5%））・行の値（¥123（12.3%））
        $this->assertSame('▲ +' . $u('¥') . '12（+5' . $u('%') . '）', (string) NumUnit::html('▲ +¥12（+5%）'));
        $this->assertSame($u('¥') . '1,234（12.3' . $u('%') . '）', (string) NumUnit::html('¥1,234（12.3%）'));
        // XServer情報の DB の使用率の括弧の中
        $this->assertSame('143.3' . $u('MB') . ' / 上限 5,000' . $u('MB'), (string) NumUnit::html('143.3MB / 上限 5,000MB'));
        $this->assertSame('使用率 1.2' . $u('%') . ' / 全体の 3.4' . $u('%'), (string) NumUnit::html('使用率 1.2% / 全体の 3.4%'));
        $this->assertSame('512' . $u('B'), (string) NumUnit::html('512B'));
        // ms・KiB も小さくする。数字と単位の間の空白1つは残す（PageSpeed Insights の値。D-220-02）
        $this->assertSame('LCP 2.5秒 / INP 200' . $u('ms'), (string) NumUnit::html('LCP 2.5秒 / INP 200ms'));
        $this->assertSame('推定される削減サイズ 18 ' . $u('KiB'), (string) NumUnit::html('推定される削減サイズ 18 KiB'));
        $this->assertSame("18\u{00A0}" . $u('KiB'), (string) NumUnit::html("18\u{00A0}KiB"));
    }

    public function test_other_text_is_escaped_and_kept(): void
    {
        // 数字に付いていない文字・時間の単位・英字の続く語は変えない。HTML の文字は逃がす
        $this->assertSame('計算にかかった時間 1.5秒', (string) NumUnit::html('計算にかかった時間 1.5秒'));
        $this->assertSame('12.34 USD', (string) NumUnit::html('12.34 USD'));
        $this->assertSame('4Bytes &lt;b&gt;', (string) NumUnit::html('4Bytes <b>'));
        $this->assertSame('読み取れない', (string) NumUnit::html('読み取れない'));
    }

    public function test_bytes_have_no_space_before_the_unit(): void
    {
        $this->assertSame('143.3MB', NumUnit::bytes((int) round(143.3 * 1024 ** 2)));
        $this->assertSame('1.0GB', NumUnit::bytes(1024 ** 3));
        $this->assertSame('512.0KB', NumUnit::bytes(512 * 1024));
        $this->assertSame('900B', NumUnit::bytes(900));
        $this->assertSame('読み取れない', NumUnit::bytes(null));
    }
}
