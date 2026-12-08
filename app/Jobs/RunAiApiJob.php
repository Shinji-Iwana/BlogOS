<?php

namespace App\Jobs;

use App\Support\AiJobTimeout;
use App\Repositories\AiGenerationRepository;
use App\Services\Ai\AiRunService;
use App\Services\Ai\AiTargetLock;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * BlogOSのAI機能のAPI実行（D-07-08、D-24）。人が画面で実行したときだけ登録される（D-07-02）。
 *
 * 料金がかかるため、失敗しても自動では再実行しない（人が画面から実行し直す）。
 */
class RunAiApiJob implements ShouldQueue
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
        public readonly int $generationId,
    ) {
        // 新規記事作成の後に、検閲と指摘での改修のやり直しを続けて行うため、AI の Job の時間切れ（最大1時間）にする（D-164-04）
        $this->timeout = AiJobTimeout::seconds();
        // AI の Queue で、AI 用の処理2本が処理する（D-164-01）
        $this->onQueue(config('blogos.ai.queue'));
    }

    public function handle(AiGenerationRepository $generations, AiRunService $service): void
    {
        $generation = $generations->find($this->generationId);
        if ($generation === null) {
            return;
        }

        $lock = AiTargetLock::acquire(AiTargetLock::key($generation->purpose, $generation->post_id, $generation->page_id, $generation->article_draft_id));
        if ($lock === false) {
            $this->release(AiTargetLock::RETRY_DELAY);

            return;
        }

        try {
            $service->runApi($generation);
        } finally {
            $lock?->release();
        }
    }

    /**
     * 時間切れなど、Job自体が失敗した場合は、実行記録を失敗にする
     */
    public function failed(?Throwable $e): void
    {
        $generation = app(AiGenerationRepository::class)->find($this->generationId);
        if ($generation !== null) {
            app(AiRunService::class)->markApiFailed($generation, 'API実行のJobが失敗しました：' . ($e?->getMessage() ?? '不明'));
        }
    }
}
