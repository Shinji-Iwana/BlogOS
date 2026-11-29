<?php

namespace App\Support;

/**
 * スラッグの表示と比較（D-29）。
 *
 * WordPress は日本語のスラッグを、URL用に符号化した形（例：%e3%83%87%e3%83%bc%e3%82%bf）で保存し、APIでもその形で返す。
 * BlogOS は取り込んだ値をそのまま保存し（同期の差分の判定のため）、画面では読める形に戻して表示する。
 * 編集案では読める形で扱い、WordPress に送ると WordPress が符号化する。比べるときは、どちらの形でも同じとみなす。
 */
class Slug
{
    /**
     * 画面に表示する形（符号化されていれば、読める形に戻す）
     */
    public static function display(?string $slug): ?string
    {
        if ($slug === null || ! str_contains($slug, '%')) {
            return $slug;
        }

        $decoded = rawurldecode($slug);

        return mb_check_encoding($decoded, 'UTF-8') ? $decoded : $slug;
    }

    /**
     * DB確認の詳細で、値の下に出す「（読める形：…）」の文字（D-140-01）。
     * URL 用の文字（%E3%83… の形）で入っている値（スラッグ・URL など）を読める形に戻したもので、戻しても同じ・戻すと文字が壊れる・長い文章（300字より長い）のときは null
     */
    public static function readable(mixed $value): ?string
    {
        if (! is_string($value) || mb_strlen($value) > 300 || ! preg_match('/%[0-9a-f]{2}/i', $value)) {
            return null;
        }
        $decoded = self::display($value);

        return $decoded !== $value ? $decoded : null;
    }

    /**
     * 同じスラッグか（符号化した形と読める形、大文字と小文字の違いを区別しない）
     */
    public static function same(?string $a, ?string $b): bool
    {
        return self::key($a) === self::key($b);
    }

    protected static function key(?string $slug): ?string
    {
        return $slug === null ? null : mb_strtolower((string) self::display($slug));
    }
}
