<?php

namespace App\Jobs;

use App\Support\AiJobTimeout;
use App\Repositories\AiBatchRepository;
use App\Services\Ai\AiBatchService;
use App\Services\Ai\AiTargetLock;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * まとめて実行の1記事（D-25）。料金がかかるため、失敗しても自動では再実行しない。
 */
class RunAiBatchItemJob implements ShouldQueue
{
    use Queueable;

    public int $timeout;

    /**
     * 同じ記事の改修が動いている間は、後に回す（AiTargetLock。D-164-01）。後に回すのは失敗に数えないよう、回数は多めにし、
     * 例外は1回で失敗にする（料金がかかるため、自動では再実行しない）。時間切れも、送り直さずに失敗にする
     */
    public int $tries = 30;

    public int $maxExceptions = 1;

    public bool $failOnTimeout = true;

    public function __construct(
        public readonly int $itemId,
    ) {
        // 記事改修 → 検閲 → 指摘での改修のやり直し → 品質診断を続けて行うため、AI の Job の時間切れ（最大1時間）にする（D-164-04）
        $this->timeout = AiJobTimeout::seconds();
        // AI の Queue で、AI 用の処理2本が処理する（D-164-01）
        $this->onQueue(config('blogos.ai.queue'));
    }

    public function handle(AiBatchRepository $batches, AiBatchService $service): void
    {
        $item = $batches->findItem($this->itemId);
        if ($item === null) {
            return;
        }

        // 同じ記事の改修が動いている間は、後に回す（lock は runItem が取る）
        if (! $service->runItem($item)) {
            $this->release(AiTargetLock::RETRY_DELAY);
        }
    }

    public function failed(?Throwable $e): void
    {
        $item = app(AiBatchRepository::class)->findItem($this->itemId);
        if ($item !== null) {
            app(AiBatchService::class)->markItemFailed($item, 'まとめて実行のJobが失敗しました：' . ($e?->getMessage() ?? '不明'));
        }
    }
}
