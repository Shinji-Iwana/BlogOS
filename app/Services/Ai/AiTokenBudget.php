<?php

namespace App\Services\Ai;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

/**
 * 1分あたりのトークン数の上限（TPM）に当たらないよう、送る前に見積もって待つ（D-164-02）。
 *
 * AI を2本で同時に動かすと、記事改修どうしなどで上限を超えやすい。OpenAI は、送った時点で「入力＋出力の上限」を見込んで
 * 上限を判定するため、送る前に同じように見積もり、直近1分に送った見込みの合計と足して、上限の一定の割合（safety）を超えるなら待つ。
 *
 * 直近1分の記録は、モデルごとに cache に置く（上限はモデルごと）。2本の処理が同時に記録しないよう、cache の lock で守る。
 * 上限は、OpenAI の応答の見出し（x-ratelimit-limit-tokens）を記録して使う（利用の段階が上がっても、設定を変えずに済む）。
 */
class AiTokenBudget
{
    protected const WINDOW = 60;

    /**
     * 送る前の見込みのトークン数（入力の文字数から見積もった入力 ＋ 出力の上限 ＋ Web検索の分）
     */
    public function estimate(string $input, int $maxOutputTokens, bool $webSearch = false): int
    {
        $config = $this->config();

        return (int) ceil(mb_strlen($input) * (float) $config['chars_to_tokens'])
            + $maxOutputTokens
            + ($webSearch ? (int) $config['web_search_reserve'] : 0);
    }

    /**
     * 見込みの分を、直近1分の記録に加える。上限の一定の割合を超えるなら、空くまで待ってから加える。
     * 待った秒数を返す。待つ時間の合計が上限（max_wait）を超える場合は、待たずに加える（上限に当たれば、OpenAiClient が待って送り直す）
     */
    public function reserve(string $model, int $tokens): int
    {
        $maxWait = (int) $this->config()['max_wait'];
        $waited = 0;

        while (true) {
            $wait = $this->tryReserve($model, $tokens, force: $waited >= $maxWait);
            if ($wait === 0) {
                return $waited;
            }
            $wait = min($wait, max(1, $maxWait - $waited));
            Sleep::for($wait)->seconds();
            $waited += $wait;
        }
    }

    /**
     * OpenAI の応答の見出しから、モデルの上限を記録する（読み取れなければ何もしない）
     */
    public function observe(string $model, ?int $limitTokens): void
    {
        if ($limitTokens !== null && $limitTokens > 0) {
            Cache::forever($this->limitKey($model), $limitTokens);
        }
    }

    /**
     * モデルの1分あたりのトークン数の上限（記録がなければ設定の値）
     */
    public function limit(string $model): int
    {
        return (int) (Cache::get($this->limitKey($model)) ?: $this->config()['tokens_per_minute']);
    }

    /**
     * 直近1分に送った見込みの合計
     */
    public function used(string $model): int
    {
        return array_sum(array_column($this->entries($model), 1));
    }

    /**
     * 加えられたら 0、待つ必要があれば待つ秒数（直近1分の最も古い記録が1分を過ぎるまで）
     */
    protected function tryReserve(string $model, int $tokens, bool $force): int
    {
        return (int) Cache::lock($this->ledgerKey($model) . ':lock', 10)->block(10, function () use ($model, $tokens, $force) {
            $entries = $this->entries($model);
            $used = array_sum(array_column($entries, 1));
            $allowed = (int) floor($this->limit($model) * (float) $this->config()['safety']);

            // 何も送っていなければ、1回で上限を超える見込みでも送る（待っても空かないため）
            if ($force || $entries === [] || $used + $tokens <= $allowed) {
                $entries[] = [$this->now(), $tokens];
                Cache::put($this->ledgerKey($model), $entries, self::WINDOW * 2);

                return 0;
            }

            return max(1, (int) ceil($entries[0][0] + self::WINDOW - $this->now()));
        });
    }

    /**
     * @return list<array{0: float, 1: int}> 直近1分の記録（送った時刻・見込みのトークン数）。古い順
     */
    protected function entries(string $model): array
    {
        $from = $this->now() - self::WINDOW;

        return array_values(array_filter((array) Cache::get($this->ledgerKey($model), []), fn ($entry) => $entry[0] > $from));
    }

    /**
     * 今の時刻（秒。小数まで）。テストで時刻を進められるよう、Carbon で数える
     */
    protected function now(): float
    {
        return Carbon::now()->getPreciseTimestamp(3) / 1000;
    }

    protected function ledgerKey(string $model): string
    {
        return "blogos:ai:tpm:{$model}";
    }

    protected function limitKey(string $model): string
    {
        return "blogos:ai:tpm-limit:{$model}";
    }

    /**
     * @return array{tokens_per_minute: int, safety: float, chars_to_tokens: float, web_search_reserve: int, max_wait: int}
     */
    protected function config(): array
    {
        return (array) config('blogos.ai.api.rate_limit');
    }
}
