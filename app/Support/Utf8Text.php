<?php

namespace App\Support;

/**
 * 外から受け取った文字列を、DB に保存できる UTF-8 に直す（D-209-01）。
 *
 * WordPress のサーバーが返すエラーページは、UTF-8 とは限らない（例：サーバーの「アクセスが多すぎる」のページが EUC-JP）。
 * そのまま保存すると DB が受け付けず、失敗の記録そのものが失敗するため、保存の前に直す。
 * ・UTF-8 ならそのまま返す
 * ・日本語の文字コード（EUC-JP・Shift_JIS）と分かれば、UTF-8 に変換する
 *   （英字の文言に別の文字コードの値が入ったもの、例：DB のエラーの文言も、全体を変換すれば読める）
 * ・どれとも分からなければ、UTF-8 として読めない部分を「?」に置き換える
 * ・UTF-8 の日本語と別の文字コードが混ざったものは、確実には見分けられない。文字化けしても、保存できる形にすることを優先する
 */
class Utf8Text
{
    /**
     * 変換を試す文字コード（UTF-8 として読めなかった場合に、この順に判定する）
     */
    public const ENCODINGS = ['eucJP-win', 'SJIS-win'];

    public static function of(?string $text): ?string
    {
        if ($text === null || mb_check_encoding($text, 'UTF-8')) {
            return $text;
        }

        $from = mb_detect_encoding($text, self::ENCODINGS, true);
        if ($from !== false) {
            $converted = mb_convert_encoding($text, 'UTF-8', $from);
            if (mb_check_encoding($converted, 'UTF-8')) {
                return $converted;
            }
        }

        return mb_scrub($text, 'UTF-8');
    }
}
