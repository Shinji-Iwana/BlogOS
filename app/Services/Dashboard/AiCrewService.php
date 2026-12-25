<?php

namespace App\Services\Dashboard;

use App\Clients\OpenAi\OpenAiClient;
use App\Enums\AiBatchItemStatus;
use App\Enums\AiBatchStatus;
use App\Enums\AiExecutionMethod;
use App\Enums\AiGenerationStatus;
use App\Enums\AiMode;
use App\Models\AiBatchItem;
use App\Models\AiGeneration;
use App\Repositories\SyncRunRepository;
use App\Services\Sync\SyncService;
use Illuminate\Support\Facades\DB;

/**
 * トップページの AI の稼働状況（ironman テーマ。D-164-03）。
 *
 * 役ごとに、実行中・待ちの数を数える。AI の実行の記録（ai_generations）と、まとめて実行の記録（ai_batch_items）、
 * 裏の処理の待ち行列（jobs）を読むだけ。
 * ・実行中：API 実行で、OpenAI に送り始めたもの（started_at がある）
 * ・待ち：API 実行で、まだ送っていないもの（Queue の順番待ち・1分あたりの上限での待ち）と、まとめて実行の待機中の記事
 * ・同期：AI 以外の裏の処理（同期・Google・定期実行・PageSpeed）と、実行中の WordPress との同期の記録（定期実行のパネルの「同期を実行中です」と同じ判定。D-210-01）。
 *   AI の同時に動く数には入れない
 * ・会話：音声の操作は、ブラウザで分かる（js/dashboard/crew.js）。ここでは数えない
 */
class AiCrewService
{
    /**
     * 同時に動かす AI の数（scripts/xserver/queue-worker-ai.sh の本数。D-164-01）
     */
    public const AI_LANES = 2;

    /**
     * 役（左から。立案 → 執筆 → 検閲 → 採点 は記事を作る順）と、受け持つ実行モード
     */
    public const MEMBERS = [
        'plan'     => ['code' => 'PLAN', 'label' => '立案', 'doing' => '立案中', 'modes' => [AiMode::TopicPlanning, AiMode::Structure, AiMode::SeoAnalysis, AiMode::ManagementSuggestion]],
        'write'    => ['code' => 'WRITE', 'label' => '執筆', 'doing' => '執筆中', 'modes' => [AiMode::NewArticle, AiMode::Revision]],
        'review'   => ['code' => 'REVIEW', 'label' => '検閲', 'doing' => '検閲中', 'modes' => [AiMode::Proofreading]],
        'score'    => ['code' => 'SCORE', 'label' => '採点', 'doing' => '採点中', 'modes' => [AiMode::QualityDiagnosis]],
        'research' => ['code' => 'RESEARCH', 'label' => '調査', 'doing' => '調査中', 'modes' => [AiMode::MaterialResearch, AiMode::MaterialDiscovery, AiMode::MaterialReview]],
        'design'   => ['code' => 'DESIGN', 'label' => '作図', 'doing' => '作図中', 'modes' => [AiMode::ImageDesign, AiMode::ImageGeneration]],
        'sync'     => ['code' => 'SYNC', 'label' => '同期', 'doing' => '同期中', 'modes' => []],
        'talk'     => ['code' => 'TALK', 'label' => '会話', 'doing' => '会話中', 'modes' => []],
    ];

    /**
     * 送り始めてから、この時間を過ぎても実行中のものは、止まったとみなして数えない（Job の時間切れの長さ）
     */
    protected function staleSeconds(): int
    {
        return (int) config('blogos.ai.api.timeout') + 120 + OpenAiClient::MAX_RATE_LIMIT_WAIT + (int) config('blogos.ai.api.rate_limit.max_wait');
    }

    /**
     * @return array{members: array<string, array{running: int, waiting: int}>, ai: int, lanes: int}
     */
    public function status(): array
    {
        $members = array_map(fn () => ['running' => 0, 'waiting' => 0], self::MEMBERS);

        foreach ($this->generationCounts() as $row) {
            $key = $this->memberOf($row->purpose);
            if ($key !== null) {
                $members[$key][$row->started ? 'running' : 'waiting'] += (int) $row->total;
            }
        }
        foreach ($this->pendingBatchItems() as $purpose => $total) {
            $key = $this->memberOf($purpose);
            if ($key !== null) {
                $members[$key]['waiting'] += (int) $total;
            }
        }

        $members['sync'] = $this->otherJobs();

        $ai = 0;
        foreach (self::MEMBERS as $key => $member) {
            if ($member['modes'] !== []) {
                $ai += $members[$key]['running'];
            }
        }

        return ['members' => $members, 'ai' => $ai, 'lanes' => self::AI_LANES];
    }

    protected function memberOf(AiMode|string|null $purpose): ?string
    {
        $mode = $purpose instanceof AiMode ? $purpose : AiMode::tryFrom((string) $purpose);
        foreach (self::MEMBERS as $key => $member) {
            if (in_array($mode, $member['modes'], true)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * API 実行の実行中の記録を、実行モード・送り始めたかごとに数える（止まったとみなすものは除く）
     */
    protected function generationCounts(): iterable
    {
        $staleFrom = now()->subSeconds($this->staleSeconds());

        return AiGeneration::query()
            ->where('execution_method', AiExecutionMethod::Api)
            ->where('status', AiGenerationStatus::Running)
            ->where(fn ($query) => $query->whereNull('started_at')->where('created_at', '>=', now()->subDay())
                ->orWhere('started_at', '>=', $staleFrom))
            ->selectRaw('purpose, started_at IS NOT NULL as started, count(*) as total')
            ->groupBy('purpose', 'started')
            ->toBase()
            ->get();
    }

    /**
     * まとめて実行の、待機中の記事（まだ実行の記録がない）を、実行モードごとに数える
     *
     * @return array<string, int>
     */
    protected function pendingBatchItems(): array
    {
        return AiBatchItem::query()
            ->join('ai_batches', 'ai_batches.id', '=', 'ai_batch_items.ai_batch_id')
            ->where('ai_batches.status', AiBatchStatus::Running)
            ->where('ai_batch_items.status', AiBatchItemStatus::Pending)
            ->selectRaw('ai_batches.purpose, count(*) as total')
            ->groupBy('ai_batches.purpose')
            ->pluck('total', 'purpose')
            ->all();
    }

    /**
     * AI 以外の裏の処理（同期・Google・定期実行・PageSpeed）：処理中・開始待ち（再試行の待ちで、開始の時刻が先のものは数えない）。
     * 処理中は、実行中の WordPress との同期の記録の数より少なくしない（Queue を通さずに動いた同期も、定期実行のパネルと同じく動いているとする。D-210-01）
     *
     * @return array{running: int, waiting: int}
     */
    protected function otherJobs(): array
    {
        $syncRuns = app(SyncRunRepository::class)->countRunning(SyncService::LOCK_SECONDS);
        if (config('queue.default') !== 'database') {
            return ['running' => $syncRuns, 'waiting' => 0];
        }

        $jobs = DB::table(config('queue.connections.database.table', 'jobs'))->where('queue', '!=', (string) config('blogos.ai.queue'));

        return [
            'running' => max($syncRuns, (clone $jobs)->whereNotNull('reserved_at')->count()),
            'waiting' => (clone $jobs)->whereNull('reserved_at')->where('available_at', '<=', now()->getTimestamp())->count(),
        ];
    }
}
