<?php

namespace App\Http\Controllers;

use App\Services\Dashboard\DashboardDataService;
use App\Services\Dashboard\DashboardStatusService;
use Illuminate\Http\JsonResponse;

/**
 * アークリアクター（ironman テーマ）の状態と動き（D-76）。
 */
class ReactorController extends Controller
{
    /**
     * 全体の状態（色）と AI の実行中か（JSON）。トップページを開いている間、js/script.js が 10秒ごとに読み、
     * 画面を開いたままで、アークリアクターと SYSTEM STATUS の帯を切り替える。DB を読むだけで、WordPress API は呼ばない
     */
    public function status(DashboardDataService $dataService, DashboardStatusService $statusService): JsonResponse
    {
        $data = $dataService->notices();
        $panels = $dataService->panels($data);

        return response()->json([
            'state'  => $statusService->overall($panels),
            'busy'   => $statusService->busy($data),
            'counts' => $statusService->counts($panels),
            // AI の稼働状況（トップページの役ごとのパネル。js/dashboard/crew.js が切り替える。D-164-03）
            'crew'   => app(\App\Services\Dashboard\AiCrewService::class)->status(),
            // 選択中のブログの同期の状態（running・queued・idle）。開いた後に始まった同期を、定期実行のパネルに出す（partials/sync-poll。D-210-02）
            'sync'   => $data['syncStatus']['state'] ?? 'idle',
            // 定期実行のパネルの中身（D-211-01。js/dashboard/schedule.js が入れ替える）
            'schedule' => $this->schedule($data),
        ]);
    }

    /**
     * 定期実行のパネルの中身（判定と HTML）
     *
     * @return array{state: string, html: string}
     */
    protected function schedule(array $data): array
    {
        $schedule = app(\App\Services\Dashboard\ScheduleRowsService::class)->build($data);

        return [
            'state' => $schedule['state'],
            'html'  => view('themes.ironman.components.dashboard.schedule-panel-body', ['schedule' => $schedule, 'url' => route('scheduled-tasks.runs')])->render(),
        ];
    }

    /**
     * 画面「アークリアクターの動き」：状態ごとの動きを並べて見比べる（色は画面の上で選ぶ）。
     * 画面「アニメーション」の「アークリアクター」の編集から開く（D-198）。どのテーマを選んでいても、ironman の見た目で出す
     */
    public function compare()
    {
        return view('reactor.compare');
    }
}
