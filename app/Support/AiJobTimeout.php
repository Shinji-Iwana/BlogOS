<?php

namespace App\Support;

/**
 * AI の Job（RunAiApiJob・RunAiBatchItemJob）の時間切れの秒数（D-164-04）。
 *
 * 1つの Job の中で、記事改修 → 検閲 → 指摘での改修のやり直し → 品質診断のように、API を続けて呼ぶため、1時間を上限にする。
 * Queue の retry_after（config/queue.php）より短くする（長いと、処理中の Job を別の処理がもう一度取り出し、二重に課金される。D-24）
 */
class AiJobTimeout
{
    public const MAX = 3600;

    public static function seconds(): int
    {
        return min(self::MAX, (int) config('queue.connections.database.retry_after', 1900) - 100);
    }
}
