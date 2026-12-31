<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * 数字と単位（D-213-04・D-217-01）：文の中に混ざった数字の単位（例：「▲ +¥12（+5%）」「45.2%（143.3MB / 上限 5,000MB）」）も、
 * 単位を span.num-unit に入れて、数字より少し小さくする（public/css/blogos.css）。
 *
 * 数字と単位だけの文字（表のセルの「45件」など）は、画面の共通のスクリプト（public/js/blogos.js の initUnits）が小さくする。
 * 文の中の数字は、そのスクリプトでは変えないため（ほかの文の数字まで変えないように）、出す画面でこの部品を通す。
 * 単位：前に付く ¥・$（全角の ￥・＄ も）、後に付く %・件・位・B・KB・MB・GB・KiB・MiB・GiB・ms（全角の ％ も）。ms のほかの時間の単位（秒など）は変えない（D-220-02）。
 */
final class NumUnit
{
    /**
     * 文字を HTML にし、数字のすぐ前後の単位を小さくする（文字そのものは変えない）
     */
    public static function html(?string $text): HtmlString
    {
        $html = e((string) $text);
        $html = (string) preg_replace('/([¥￥$＄])(?=-?\d)/u', '<span class="num-unit">$1</span>', $html);
        // 数字と単位の間の空白は1つまで（例：PageSpeed Insights の「18 KiB」。間は改行しない空白のこともある）
        $html = (string) preg_replace('/(?<=\d)([ \x{00A0}]?)(%|％|件|位|KiB|MiB|GiB|KB|MB|GB|ms|B)(?![A-Za-z])/u', '$1<span class="num-unit">$2</span>', $html);

        return new HtmlString($html);
    }

    /**
     * 容量（バイト数）を「値＋単位」で書く（値と単位の間に空白を入れない。例：143.3MB）。読み取れないときは「読み取れない」
     */
    public static function bytes(?int $bytes): string
    {
        if ($bytes === null) {
            return '読み取れない';
        }
        foreach (['GB' => 1024 ** 3, 'MB' => 1024 ** 2, 'KB' => 1024] as $unit => $base) {
            if ($bytes >= $base) {
                return number_format($bytes / $base, 1) . $unit;
            }
        }

        return number_format($bytes) . 'B';
    }
}
