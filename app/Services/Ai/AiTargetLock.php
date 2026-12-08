<?php

namespace App\Services\Ai;

use App\Enums\AiMode;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

/**
 * 同じ記事の改修を、AI の2本の処理で同時に動かさない（D-164-01）。
 *
 * 2本で同時に改修すると、同じ編集案を2本が書き換える・作業中の編集案が2つできるおそれがある。
 * 記事改修の Job は、記事（新規記事の編集案は編集案）ごとの lock を取ってから動き、取れなければ少し後に回す。
 * 改修以外（品質診断・教材の調査など）は、記録を足すだけで書き換えないため、lock を取らない。
 */
class AiTargetLock
{
    /**
     * 後に回すときに待つ秒数
     */
    public const RETRY_DELAY = 60;

    /**
     * lock の鍵（lock が要らなければ null）
     */
    public static function key(?AiMode $mode, ?int $postId, ?int $pageId, ?int $draftId = null): ?string
    {
        if ($mode !== AiMode::Revision) {
            return null;
        }

        return match (true) {
            $postId !== null  => "blogos:ai:target:post:{$postId}",
            $pageId !== null  => "blogos:ai:target:page:{$pageId}",
            $draftId !== null => "blogos:ai:target:draft:{$draftId}",
            default           => null,
        };
    }

    /**
     * lock を取る。鍵がなければ取らずに、取れたこととする（null を返す）。取れなければ false。
     * 処理が途中で止まっても残り続けないよう、AI の Job の時間切れと同じ長さで外れるようにする
     */
    public static function acquire(?string $key): Lock|false|null
    {
        if ($key === null) {
            return null;
        }
        $lock = Cache::lock($key, \App\Support\AiJobTimeout::seconds());

        return $lock->get() ? $lock : false;
    }
}
