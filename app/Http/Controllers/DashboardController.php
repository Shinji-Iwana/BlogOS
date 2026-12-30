<?php

namespace App\Http\Controllers;

use App\Services\Dashboard\DashboardDataService;
use App\Services\Notices\NoticeService;
use Illuminate\Http\Request;
use App\Services\Dashboard\DashboardStatusService;

class DashboardController extends Controller
{
    public function __construct(
        protected DashboardDataService $dataService,
        protected DashboardStatusService $statusService,
    ) {
    }

    /**
     * トップページ。見た目は選んだテーマで表示する（テーマに dashboard/index があれば、そちら。D-16-01・D-49）。
     *
     * ブログが1件もない場合は、テーマ側でブログ登録へ誘導する。
     * 選択中のブログがない場合は null のまま表示し、画面上部の切り替えから選ばせる（表示のためにDBを書き換えない）。
     * 同期の結果と未解決の問題は、DBから読んで表示する（D-01-05）。
     * お知らせのデータから、領域ごとの状態のパネルと BlogOS 全体の状態を出して渡す（D-49-07。
     * 各画面への入口は、ヘッダーのメニューバーに移した。D-167-01）。
     * データは DashboardDataService（音声の「今の状況」と共通。D-58）。
     */
    public function index(Request $request, NoticeService $notices)
    {
        // サーバー環境の点検（D-88）で比べる、Web 側の PHP の版を記録する（点検はコマンドで動くため）
        \App\Services\EnvironmentCheckService::rememberWebPhp();

        // お知らせの記録を更新する（D-74。お知らせの失敗で、トップページを止めない）
        try {
            $notices->refresh();
        } catch (\Throwable $e) {
            report($e);
        }

        $data = $this->dataService->notices();

        // 領域ごとの状態（ironman はパネルとアークリアクターの色で表す）
        $panels = $this->dataService->panels($data);

        return view('dashboard.index', $data + [
            'statusPanels' => $panels,
            'statusCounts' => $this->statusService->counts($panels),
            'systemState'  => $this->statusService->overall($panels),
            'systemBusy'   => $this->statusService->busy($data),
            // AI の稼働状況（ironman のトップページ。D-164-03）
            'aiCrew'       => app(\App\Services\Dashboard\AiCrewService::class)->status(),
            // 定期実行のパネルの行（ironman のトップページだけ。D-211-01）
            'schedule'     => app(\App\Services\ThemeService::class)->current() === \App\Support\Animations::THEME ? app(\App\Services\Dashboard\ScheduleRowsService::class)->build($data) : null,
            // 数字のパネル（記事ステータス・アクセス解析・収益サマリー・SEOスコア・DB の使用率。ironman のトップページだけ。D-206）
            'overview'     => $this->overview($data['selectedBlog']),
            'noticePopup'  => $this->noticePopup($request, $notices),
            'backupCreated' => $this->backupCreated(),
        ]);
    }

    /**
     * ironman のトップページの数字のパネルのデータ（D-206）と、ワイドモニターの幅でだけ出す詳細のパネルのデータ（D-208）。blank のテーマと、ブログを選んでいないときは null（DB を読まない）
     *
     * @return array<string, array>|null
     */
    protected function overview(?\App\Models\Blog $blog): ?array
    {
        if ($blog === null || app(\App\Services\ThemeService::class)->current() !== \App\Support\Animations::THEME) {
            return null;
        }
        $service = app(\App\Services\Dashboard\DashboardOverviewService::class);
        // ワイドモニターの幅でだけ出す詳細のパネル（D-208。出すかどうかは CSS で決めるため、データはいつも作る）
        $detail = app(\App\Services\Dashboard\DashboardDetailService::class);

        return [
            'articles'       => $service->articles($blog),
            'access'         => $service->access($blog),
            'revenue'        => $service->revenue($blog),
            'seo'            => $service->seo($blog),
            'database'       => $service->database($blog),
            'categories'     => $detail->categories($blog, $this->dataService->linkChecker()),
            'search'         => $detail->search($blog),
            'access_detail'  => $detail->access($blog),
            'revenue_detail' => $detail->revenue($blog),
        ];
    }

    /**
     * 月1回のバックアップを作った後、トップページに1回だけ出す「作成しました」（D-89。ダウンロードを促す）
     */
    protected function backupCreated(): ?\App\Models\Backup
    {
        try {
            return app(\App\Services\BackupService::class)->announce();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * 未確認のお知らせのポップアップ（D-74）。変動も解消もしていない未確認のお知らせがあり、
     * ログインしてから見せていない（このログインで、まだ見せていないお知らせがある）ときだけ開く
     *
     * @return array{count: int, notices: \Illuminate\Support\Collection}|null
     */
    protected function noticePopup(Request $request, NoticeService $notices): ?array
    {
        $open = $notices->open(5);
        if ($open->isEmpty()) {
            return null;
        }

        // このログインで見せた一番新しいお知らせ（ログインし直すと、セッションが新しくなり、また開く）
        $latestId = (int) \App\Models\Notice::open()->max('id');
        if ($latestId <= (int) $request->session()->get('notices.popup_shown', 0)) {
            return null;
        }
        $request->session()->put('notices.popup_shown', $latestId);

        return ['count' => $notices->openCount(), 'notices' => $open];
    }
}
