<?php

namespace App\Http\Controllers;

use App\Enums\AiBatchTarget;
use App\Enums\AiMode;
use App\Http\Controllers\Concerns\UsesSelectedBlog;
use App\Jobs\RunScheduledTaskJob;
use App\Models\ScheduledTaskRun;
use App\Repositories\BlogAiSettingRepository;
use App\Repositories\BlogRepository;
use App\Services\Ai\AiBatchService;
use App\Services\Ai\AutoReevaluationService;
use App\Services\Schedule\ScheduledTaskService;
use App\Services\ServerStatusService;
use App\Support\DisplayTime;
use App\Support\ListSettings\Definitions\ScheduledTaskDetailRunList;
use App\Support\ListSettings\Definitions\ScheduledTaskRunList;
use App\Support\ListSettings\ListTable;
use App\Support\ScheduledTasks;
use App\Support\SortableList;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * 定期実行の一覧・詳細・時刻の変更・今すぐ実行・履歴（D-44）。定期実行はブログ全体の処理のため、選択中のブログに関係しない。
 * メニューの「設定 → 定期実行」で一覧の画面（scheduled-tasks/index）を開き、名前から詳細の画面（scheduled-tasks/show）を開く（D-180-01）。
 * 時刻の変更は、詳細の画面の「詳細」パネルの編集のアイコンで、設定のポップアップ（scheduled-tasks/modal。D-63）を開いて行う。
 * 今すぐ実行は、一覧・詳細の画面の「即時実行」ボタンで、確認のポップアップ（scheduled-tasks/run-modal）を出してから送る（D-180-02。以前のメニューの「設定 → 即時実行」はなくした）。
 */
class ScheduledTaskController extends Controller
{
    use UsesSelectedBlog;

    public function __construct(
        protected ScheduledTaskService $service,
        protected BlogAiSettingRepository $aiSettings,
    ) {
    }


    /**
     * 定期実行の一覧（メニューの「設定 → 定期実行」。D-180-01）。13個の定期実行を、設定の値と一緒に共通の一覧の表で出す。
     * 最初はメニューと同じ並び（ScheduledTasks::MENU。見出し「定期実行」に ↑）。見出しで並べ替える（App\Support\SortableList）
     */
    public function index()
    {
        $rows = collect($this->taskRows());

        return view('scheduled-tasks.index', [
            'list' => new SortableList($rows, 'tasks', [
                'label'   => 'position',
                'enabled' => fn ($row) => $row['enabled'] ? 0 : 1,
                'next'    => fn ($row) => $row['nextAt']?->getTimestamp(),
                'last'    => fn ($row) => $row['lastRun']?->started_at?->getTimestamp(),
            ], ['label', 'asc']),
        ]);
    }

    /**
     * 定期実行の詳細（一覧の名前から開く。D-180-01）。「詳細」パネルに、設定の値を2列の表で出す。
     * 記事の再評価は、その下に「今日の時点で対象になる記事」パネル（以前は画面「AIの設定」。D-188-03）、
     * 古い記録の削除は、その下に「古い記録の削除」パネル（以前は画面「XServer情報」。D-188-04）を出す
     */
    public function show(Request $request, string $key)
    {
        abort_if(! in_array($key, ScheduledTasks::MENU, true), 404);

        return view('scheduled-tasks.show', [
            'row'     => $this->taskRows()[$key],
            // 一番下の「履歴」パネル：この定期実行の記録だけ（共通の一覧パネル。D-189-05）
            'history' => new ListTable(app(ScheduledTaskDetailRunList::class)->forTask($key), $request),
        ] + match ($key) {
            'ai:auto-reevaluate' => $this->reevaluationTargets(),
            'model:prune'        => $this->prunableTargets(),
            default              => [],
        });
    }

    /**
     * 記事の再評価：今日の時点で対象になる記事（有効・無効にかかわらず出す。選択中のブログの記事。D-25・D-188-03）。
     * 表は共通の一覧の表（SortableList）。最初は再評価する順（見出し「順」に ↑）
     *
     * @return array{reevaluationBlog: \App\Models\Blog|null, targetList?: SortableList, targetTotal?: int, remaining?: int}
     */
    protected function reevaluationTargets(): array
    {
        $blog = app(BlogRepository::class)->findSelected();
        if ($blog === null) {
            return ['reevaluationBlog' => null];
        }
        $targets = collect(app(AiBatchService::class)->targets($blog, AiMode::QualityDiagnosis, AiBatchTarget::NeedsReevaluation))
            ->values()->map(fn ($row, $index) => $row + ['order' => $index + 1]);

        return [
            'reevaluationBlog' => $blog,
            'targetTotal'      => $targets->count(),
            'remaining'        => app(AutoReevaluationService::class)->remainingToday($blog),
            'targetList'       => new SortableList($targets, 'targets', [
                'order'     => 'order',
                'reason'    => fn ($row) => $row['reason']?->label(),
                'article'   => fn ($row) => $row['article']->title_raw,
                'score'     => fn ($row) => $row['evaluation']?->score,
                'evaluated' => fn ($row) => $row['evaluation']?->created_at?->getTimestamp(),
            ], ['order', 'asc']),
        ];
    }

    /**
     * 古い記録の削除：記録ごとの件数・一番古い日付・今削除の対象（全ブログ共通。D-188-04。以前は画面「XServer情報」のパネル）。
     * 表は共通の一覧の表（SortableList）。最初は決まった記録の順（見出し「記録」に ↑。D-177-01）
     *
     * @return array{prunableList: SortableList}
     */
    protected function prunableTargets(): array
    {
        $prunable = collect(app(ServerStatusService::class)->prunable())->values();

        return [
            'prunableList' => new SortableList($prunable, 'prunable', [
                'label'    => fn ($item) => $prunable->search($item),
                'rule'     => 'rule',
                'rows'     => 'rows',
                'oldest'   => 'oldest',
                'prunable' => 'prunable',
            ], ['label', 'asc']),
        ];
    }

    /**
     * 一覧・詳細に出す、定期実行ごとの値（ScheduledTasks::MENU の順）
     *
     * @return array<string, array{key: string, position: int, label: string, task: array, enabled: bool, enabledNote: string|null, when: string, warnings: list<string>, nextAt: \Carbon\CarbonImmutable|null, next: string, lastRun: ScheduledTaskRun|null}>
     */
    protected function taskRows(): array
    {
        $settings = $this->service->settings();
        $warnings = $this->service->orderWarnings($settings);
        $blog = app(BlogRepository::class)->findSelected();
        $ai = $blog ? $this->aiSettings->forBlog($blog) : null;
        $lastRuns = ScheduledTaskRun::whereIn('id', ScheduledTaskRun::whereIn('task_key', ScheduledTasks::MENU)->groupBy('task_key')->selectRaw('MAX(id)'))
            ->get()->keyBy('task_key');

        $rows = [];
        foreach (ScheduledTasks::MENU as $key) {
            $task = ScheduledTasks::get($key);
            $setting = $this->service->setting($key, $settings);
            // 有効・無効：ブログごとに決めるもの（教材情報の同期・記事の再評価）は、選択中のブログの AI の設定（D-63-03・D-64）
            $blogColumn = $task['blog_setting'] ?? ($key === 'ai:auto-reevaluate' ? 'auto_reevaluation_enabled' : null);
            if ($blogColumn !== null) {
                $enabled = $ai !== null && (bool) $ai->{$blogColumn};
                $enabledNote = $blog?->display_name ?? 'ブログが選ばれていません';
            } else {
                $enabled = $setting['enabled'];
                $enabledNote = $task['can_disable'] ? null : '止められません';
            }

            $nextAt = $enabled ? $this->service->nextRunAt($key, $settings) : null;
            $rows[$key] = [
                'key'         => $key,
                'position'    => count($rows),
                'label'       => ScheduledTasks::menuLabel($key),
                'task'        => $task,
                'enabled'     => $enabled,
                'enabledNote' => $enabledNote,
                'when'        => self::when($task, $setting),
                'warnings'    => $warnings[$key] ?? [],
                'nextAt'      => $nextAt,
                'next'        => $nextAt ? DisplayTime::format($nextAt, 'Y-m-d H:i')
                    : ($enabled && ($task['after_all'] ?? false) ? 'その日の定期実行が全て終わった後' : '無効'),
                'lastRun'     => $lastRuns->get($key),
            ];
        }

        return $rows;
    }

    /**
     * 「いつ」の文（例：毎日 03:00・毎週 月曜 07:00・毎月 1日 05:10）
     *
     * @param  array{frequency: string, weekday: int|null, monthday: int|null, time: string|null}  $setting
     */
    protected static function when(array $task, array $setting): string
    {
        return match (true) {
            (bool) ($task['after_all'] ?? false) => '毎日、その日の定期実行が全て終わった後',
            $setting['frequency'] === 'monthly'  => "毎月 {$setting['monthday']}日 {$setting['time']}",
            $setting['frequency'] === 'weekly'   => '毎週 ' . ScheduledTasks::WEEKDAYS[$setting['weekday']] . "曜 {$setting['time']}",
            default                              => "毎日 {$setting['time']}",
        };
    }

    /**
     * 定期実行履歴（メニューの「履歴 → 定期実行履歴」。定期実行ごとにしぼり込める。D-63-08）
     */
    /**
     * 実行の記録の条件パネル・一覧パネルは、表示項目の設定で決める（D-153。ScheduledTaskRunList）。
     * 以前の「定期実行」の絞り込み（task）は、検索可の項目「内容」に置き換えた
     */
    public function runs(Request $request)
    {
        return view('scheduled-tasks.runs', [
            'list'   => new ListTable(app(ScheduledTaskRunList::class), $request),
            'latest' => ScheduledTaskRun::latest('started_at')->latest('id')->first(),
        ]);
    }

    public function update(Request $request, string $key)
    {
        $task = ScheduledTasks::get($key);
        abort_if($task === null, 404);

        $warnings = $this->service->save($key, $this->validated($request, $key), $request->user()?->id);

        return $this->saved($task, $warnings);
    }

    /**
     * いつと、選択中のブログの有効・無効を保存する（有効・無効をブログごとに決める定期実行。例：教材の定期チェック。D-63-03）
     */
    public function updateWithBlog(Request $request, string $key)
    {
        $task = ScheduledTasks::get($key);
        abort_if($task === null || ! isset($task['blog_setting']), 404);
        $blog = $this->selectedBlog();
        $validated = $this->validated($request, $key);

        $warnings = $this->service->save($key, $validated, $request->user()?->id);

        // ブログの AI の設定がまだなければ、既定の値で作る（自動の再評価のモデルなど）
        $current = $this->aiSettings->forBlog($blog);
        $enabled = (bool) ($validated['enabled'] ?? false);
        $this->aiSettings->save($blog, [$task['blog_setting'] => $enabled] + ($current->exists ? [] : Arr::except($current->getAttributes(), ['blog_id'])), $request->user()?->id);

        return $this->saved($task, $warnings, "（{$blog->display_name}：" . ($enabled ? '有効' : '無効') . '）');
    }

    /**
     * 毎月の定期実行（バックアップの作成）は、毎月だけ（毎日・毎週には変えられない。D-89）
     *
     * @return array{frequency: string, weekday?: int|string|null, monthday?: int|string|null, time: string, enabled?: bool|string|null}
     */
    protected function validated(Request $request, string $key): array
    {
        return $request->validate([
            'frequency' => ['required', Rule::in(ScheduledTasks::isMonthly($key) ? ['monthly'] : ['daily', 'weekly'])],
            'weekday'   => ['nullable', 'required_if:frequency,weekly', 'integer', 'between:0,6'],
            'monthday'  => ['nullable', 'required_if:frequency,monthly', 'integer', 'between:1,' . ScheduledTasks::MONTHDAY_MAX],
            'time'      => ['required', 'date_format:H:i'],
            'enabled'   => ['nullable', 'boolean'],
        ]);
    }

    /**
     * 開いていた画面に戻る（メニューのポップアップから保存する。D-63）
     *
     * @param  list<string>  $warnings
     */
    protected function saved(array $task, array $warnings, string $suffix = '')
    {
        $redirect = back()->with('status', "「{$task['label']}」の設定を保存しました{$suffix}（次の定期実行から反映されます）。");

        return $warnings === [] ? $redirect : $redirect->withErrors(['order' => "「{$task['label']}」：" . implode(' ', $warnings)]);
    }

    public function run(Request $request, string $key)
    {
        $task = ScheduledTasks::get($key);
        abort_if($task === null || ! $task['manual'], 404);

        $running = ScheduledTaskRun::where('task_key', $key)->where('status', 'running')
            ->where('started_at', '>=', now()->subHours(ScheduledTaskRun::STALE_HOURS))->exists();
        if ($running) {
            return back()->withErrors(['run' => "「{$task['label']}」は実行中です。終わってから実行してください。"]);
        }

        RunScheduledTaskJob::dispatch($key, $request->user()?->id);

        // 一覧・詳細の画面の「即時実行」から送る（D-180-02）。結果は、定期実行履歴で見る
        return back()->with('status', '「' . ScheduledTasks::menuLabel($key) . '」を Queue に登録しました（結果は、しばらくしてから「定期実行履歴」で確認できます）。');
    }
}
