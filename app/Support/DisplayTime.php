<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * 画面に表示する日時。DBのUTCの値を、表示用のタイムゾーン（config/blogos.php display_timezone）に変換する（D-19-03）。
 *
 * 画面に出す形は、全画面で次の3つにそろえる（D-221-01）。入力欄（type="date" など）に入れる値・URL・保存する値・AI に渡す文は、この形にしない
 * - 日時：yyyy/MM/dd HH:mm:ss（DATE_TIME）
 * - 日付（年あり）：yyyy/MM/dd（DATE）
 * - 日付（年なし）：MM/dd（MONTH_DAY。グラフの目盛りなど、年が分かる場所だけ）
 */
class DisplayTime
{
    public const DATE_TIME = 'Y/m/d H:i:s';

    public const DATE = 'Y/m/d';

    public const MONTH_DAY = 'm/d';

    /**
     * UTC で保存している日時（_at・_gmt など）を、日本時間にして出す
     */
    public static function format(DateTimeInterface|string|null $value, string $format = self::DATE_TIME): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return Carbon::parse($value)
            ->timezone(config('blogos.display_timezone', 'Asia/Tokyo'))
            ->format($format);
    }

    /**
     * 日付（年あり。yyyy/MM/dd）。日付だけの値（date の列・日本時間で数えた日）は、タイムゾーンを変えずにそのまま出す（D-221-01）
     */
    public static function date(DateTimeInterface|string|null $value): string
    {
        return self::day($value, self::DATE);
    }

    /**
     * 日付（年なし。MM/dd）。タイムゾーンを変えない（D-221-01）
     */
    public static function monthDay(DateTimeInterface|string|null $value): string
    {
        return self::day($value, self::MONTH_DAY);
    }

    /**
     * 日付の期間（yyyy/MM/dd〜yyyy/MM/dd。D-221-01）
     */
    public static function dateRange(DateTimeInterface|string|null $from, DateTimeInterface|string|null $to): string
    {
        return self::date($from) . '〜' . self::date($to);
    }

    /**
     * 文の中の日付（yyyy-MM-dd）を yyyy/MM/dd にする（外から取った文・まとめた値の中の日付。D-221-01）
     */
    public static function dates(?string $text): ?string
    {
        return $text === null ? null : preg_replace_callback('/(?<![\d\/-])(\d{4})-(\d{2})-(\d{2})(?![\d-])/', fn ($m) => "{$m[1]}/{$m[2]}/{$m[3]}", $text);
    }

    protected static function day(DateTimeInterface|string|null $value, string $format): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return ($value instanceof DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value))->format($format);
    }

    /**
     * 列の名前つきの値を、画面に出す形にする（D-72-04）。変更の記録の変更前・変更後や、取り込んだデータの列の値に使う。
     *
     * 名前が _at・_gmt で終わる日時（UTC で保存している）は、日本時間にする。それ以外（WordPress の date・modified は、
     * WordPress のサイトのタイムゾーンの時刻のまま保存している）は、時刻を変えずに形だけそろえる（日付だけの値も。D-221-01）。
     * WordPress が「日時なし」で入れる 0000-00-00 00:00:00 は、そのまま返す
     */
    public static function value(string $field, mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return self::format($value);
        }
        if (! is_string($value) || str_starts_with($value, '0000-00-00')) {
            return $value;
        }
        if (self::isDateTime($value)) {
            return preg_match('/(_at|_gmt)$/', $field) ? self::format($value) : self::day($value, self::DATE_TIME);
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return self::date($value);
        }

        return $value;
    }

    /**
     * WordPress API の応答の本文の日時を、日本時間にする（WordPress API情報の画面。D-72-04）。直した値には「（日本時間）」を付ける。
     *
     * - date_gmt などの _gmt の値（UTC）は、日本時間にする
     * - date・modified など、同じ名前の _gmt がある値は、その _gmt から日本時間にする（サイトのタイムゾーンによらず、そろえる）
     * - そのほか、タイムゾーンが付いた日時（例：2026-10-07T04:30:00+00:00）も、日本時間にする
     */
    public static function apiBody(mixed $body): mixed
    {
        if (! is_array($body)) {
            return $body;
        }

        $original = $body;
        foreach ($original as $key => $value) {
            if (is_array($value)) {
                $body[$key] = self::apiBody($value);

                continue;
            }
            if (! is_string($value)) {
                continue;
            }
            $gmt = is_string($key) ? ($original[$key . '_gmt'] ?? null) : null;
            if (is_string($key) && str_ends_with($key, '_gmt') && self::isDateTime($value)) {
                $body[$key] = self::japan($value . '+00:00');
            } elseif (is_string($gmt) && self::isDateTime($gmt)) {
                $body[$key] = self::japan($gmt . '+00:00');
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:?\d{2})$/', $value)) {
                $body[$key] = self::japan($value);
            }
        }

        return $body;
    }

    /**
     * WordPress API の応答のヘッダーの日時（Date・Last-Modified・Expires。GMT）を、日本時間にする（D-72-04）
     *
     * @param array<string, list<string>> $headers
     * @return array<string, list<string>>
     */
    public static function apiHeaders(array $headers): array
    {
        foreach ($headers as $name => $values) {
            if (in_array(strtolower($name), ['date', 'last-modified', 'expires'], true)) {
                $headers[$name] = array_map(fn (string $value) => strtotime($value) !== false ? self::japan($value) : $value, $values);
            }
        }

        return $headers;
    }

    protected static function isDateTime(string $value): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}$/', $value);
    }

    protected static function japan(string $value): string
    {
        return self::format($value) . '（日本時間）';
    }
}
