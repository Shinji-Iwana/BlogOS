<?php

namespace App\Services\Dashboard;

use App\Enums\AffiliateLinkCheckResult;
use App\Enums\AffiliateProgramStatus;
use App\Enums\DraftState;
use App\Models\AffiliateProgram;
use App\Models\ArticleDraft;
use App\Models\ScheduledTaskRun;
use App\Models\WordPressComponent;
use App\Repositories\AiPriceRepository;
use App\Repositories\BlogRepository;
use App\Services\Ai\AiApiPolicy;
use App\Services\Ai\AiCreditService;
use App\Services\Articles\InternalLinkChecker;
use App\Services\Articles\LinkSwitchService;
use App\Services\Sync\SyncStatusService;
use App\Support\ScheduledTasks;

/**
 * トップページのお知らせと状態のパネルのデータ（D-49-07）。
 *
 * トップページ（DashboardController）と、音声の「今の状況」（VoiceTools。D-58）で同じデータを使う。
 */
class DashboardDataService
{
    public function __construct(
        protected BlogRepository $blogRepository,
        protected SyncStatusService $syncStatusService,
        protected AiPriceRepository $priceRepository,
        protected DashboardStatusService $statusService,
    ) {
    }

    /** 内部リンクの点検（1回の表示の中で、点検の結果を使い回す。トップページのカテゴリ別のパネルでも使う。D-208） */
    protected ?InternalLinkChecker $linkChecker = null;

    public function linkChecker(): InternalLinkChecker
    {
        return $this->linkChecker ??= app(InternalLinkChecker::class);
    }

    /**
     * お知らせのデータ
     *
     * @return array<string, mixed>
     */
    public function notices(): array
    {
        $selectedBlog = $this->blogRepository->findSelected();

        // API実行の料金表のお知らせ（D-31-03）：確認待ちの値下がり、読み取れなかった料金、直近7日の値上がり
        $latestCheck = $this->priceRepository->latestCheck();

        return [
            'blogs'        => $this->blogRepository->getAll(),
            'selectedBlog' => $selectedBlog,
            'syncStatus'   => $selectedBlog ? $this->syncStatusService->forBlog($selectedBlog) : null,
            'priceNotice'  => [
                'pending' => $this->priceRepository->pending()->count(),
                'failed'  => $latestCheck !== null && ! $latestCheck->succeeded(),
                'applied' => $this->priceRepository->appliedSince(now()->subDays(7)),
            ],
            // 公開された記事へのリンクに切り替える編集案（D-39）と、収益記事へのリンクを入れる編集案（D-93-02）
            'linkSwitchDrafts' => $selectedBlog ? ArticleDraft::where('blog_id', $selectedBlog->id)->whereIn('auto_reason', [LinkSwitchService::REASON, \App\Services\Articles\RevenueLinkService::REASON])
                ->whereIn('state', [DraftState::Editing->value, DraftState::Review->value])->count() : 0,
            // 定期実行（D-44）：前回が失敗した定期実行と、定期実行が長く動いていないこと（cron の停止の疑い）
            'scheduleNotice' => $this->scheduleNotice(),
            // 内部リンクのリンク切れ（D-42）
            'brokenLinks' => $selectedBlog ? $this->linkChecker()->counts($selectedBlog)['broken'] : 0,
            // WordPress の更新・公開停止のプラグイン（D-38）
            'wordpressNotice' => $selectedBlog ? [
                'updates' => WordPressComponent::where('blog_id', $selectedBlog->id)->where('update_available', true)->count(),
                'closed'  => WordPressComponent::where('blog_id', $selectedBlog->id)->where('wporg_state', 'closed')->count(),
            ] : ['updates' => 0, 'closed' => 0],
            // サーバー環境の点検（D-88）：すぐ対応（セキュリティの修正が入っていない・部品の脆弱性）と、計画して対応（サポートの終わりが近い）
            'environmentNotice' => [
                'security' => \App\Models\EnvironmentCheck::where('level', \App\Models\EnvironmentCheck::SECURITY)->pluck('label')->all(),
                'support'  => \App\Models\EnvironmentCheck::where('level', \App\Models\EnvironmentCheck::SUPPORT)->pluck('label')->all(),
            ],
            // 月1回のバックアップ（D-89）：最後の作成の失敗・作れていない日数・ダウンロードしていないファイル
            'backupNotice' => app(\App\Services\BackupService::class)->noticeState(),
            // アフィリエイトのリンクの確認で、提携終了の疑いがあるプログラムの数（D-33-09）
            'affiliateSuspects' => $selectedBlog ? AffiliateProgram::where('blog_id', $selectedBlog->id)
                ->whereIn('status', [AffiliateProgramStatus::Active, AffiliateProgramStatus::Unconfirmed])
                ->where('check_result', AffiliateLinkCheckResult::Suspect)->count() : 0,
        ];
    }

    /**
     * 領域ごとの状態のパネル（DashboardStatusService::panels）
     *
     * @param  array<string, mixed>  $notices  notices() の結果
     */
    public function panels(array $notices): array
    {
        return $this->statusService->panels($notices, app(AiCreditService::class)->status(), app(AiApiPolicy::class)->isConfigured());
    }

    /**
     * @return array{failed: list<string>, stopped: bool}
     */
    protected function scheduleNotice(): array
    {
        $failed = [];
        foreach (array_keys(ScheduledTasks::TASKS) as $key) {
            $last = ScheduledTaskRun::where('task_key', $key)->latest('started_at')->latest('id')->first();
            if ($last !== null && ($last->status === 'failed' || $last->isStale())) {
                $failed[] = $last->label();
            }
        }

        // 一度でも定期実行が動いた後に、26時間以上動いていなければ、cron が止まっている疑い
        $lastScheduled = ScheduledTaskRun::where('trigger', 'scheduled')->max('started_at');

        return ['failed' => $failed, 'stopped' => $lastScheduled !== null && now()->subHours(26)->gt($lastScheduled)];
    }
}
