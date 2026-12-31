{{--
    定期実行の設定のポップアップ（D-63）。1つの定期実行の「いつ」（毎日・毎週・時刻）と「有効」の設定。

    画面「定期実行」の詳細の「詳細」パネルの編集のアイコンを押した場合に表示する（data-modal-open="scheduled-blogs-sync-modal" など。D-180-01。
    App\Support\ScheduledTasks::MENU の定期実行ごとに、layouts/header から読み込む）。
    テーマ切替・課金の登録のポップアップと同じ形。今すぐ実行のボタンは付けない（画面「定期実行」の一覧・詳細にある。D-180-02）。
    保存は scheduled-tasks.update。保存した後は、開いていた画面に戻る。
    有効・無効をブログごとに決める定期実行（教材の定期チェック）は、選択中のブログの設定も保存する（scheduled-tasks.update-blog。D-63-03）。
    入力の誤りで戻ったときは、ポップアップを開いたままにして誤りを出す。
    受け取る値：$taskKey（App\Support\ScheduledTasks のキー。例：blogs:sync）・$modalId・$title
--}}

@php
    $scheduledTask = \App\Support\ScheduledTasks::get($taskKey);
    $scheduleService = app(\App\Services\Schedule\ScheduledTaskService::class);
    $scheduleSetting = $scheduleService->setting($taskKey);
    $scheduleFailed = old('_form') === $modalId && $errors->any();
    $scheduleValues = $scheduleFailed
        ? ['frequency' => old('frequency'), 'weekday' => old('weekday') !== null ? (int) old('weekday') : null, 'monthday' => old('monthday') !== null ? (int) old('monthday') : null, 'time' => old('time'), 'enabled' => (bool) old('enabled')]
        : $scheduleSetting;

    // 有効・無効をブログごとに決める定期実行（教材の定期チェック）：有効は、選択中のブログの AI の設定（D-63-03）
    $blogColumn = $scheduledTask['blog_setting'] ?? null;
    if ($blogColumn !== null && ! $scheduleFailed) {
        $scheduleValues['enabled'] = $selectedBlog !== null && (bool) app(\App\Repositories\BlogAiSettingRepository::class)->forBlog($selectedBlog)->{$blogColumn};
    }
    $blogTip = match ($taskKey) {
        'materials:check' => '選択中のブログ（' . ($selectedBlog?->display_name ?? 'なし') . '）で有効にすると、前回の調査から' . config('blogos.materials.check.interval_months')
            . 'か月が過ぎた教材を、1日に' . config('blogos.materials.check.daily_limit') . "件まで、AI で調べ直します（API実行・Web検索を使う・料金がかかります。モデルは「教材の調査」の標準）。\n"
            . '新しい版・後継の講座などは「新しい教材の候補」、情報の変化は「教材の情報の案」になり、「教材案一覧」で人が確認して登録します。有効・無効は、ブログごとに決めます。',
        default => '選択中のブログ（' . ($selectedBlog?->display_name ?? 'なし') . '）で有効にするかを決めます。有効・無効は、ブログごとに決めます。',
    };
@endphp

<div
    id="{{ $modalId }}"
    class="blog-switch-modal site-modal schedule-modal"
    data-modal-mode="edit"
    @if ($scheduleFailed) data-modal-autoopen @endif
>

    <div
        class="blog-switch-dialog"
    >

        @include('partials.modal-title', ['title' => $title, 'kindIcon' => 'schedule', 'tip' => "定期実行：{$scheduledTask['description']}。\n" . (isset($scheduledTask['tip']) ? $scheduledTask['tip'] . "\n" : '') . "時刻は日本時間です。変えると、次の定期実行から反映されます（サーバーでの作業は要りません）。\n今すぐ実行は画面「定期実行」の「即時実行」、実行の記録はメニューの「履歴 → 定期実行履歴」にあります。"])

        @if ($scheduleFailed)
            <ul class="text-error">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif

        @foreach ($scheduleService->orderWarnings()[$taskKey] ?? [] as $warning)
            <p class="text-error">順番の注意：{{ $warning }}</p>
        @endforeach

        <form
            method="POST"
            action="{{ $blogColumn !== null ? route('scheduled-tasks.update-blog', ['key' => $taskKey]) : route('scheduled-tasks.update', ['key' => $taskKey]) }}"
        >

            @csrf
            @method('PUT')
            <input type="hidden" name="_form" value="{{ $modalId }}">
            @if ($blogColumn !== null)
                @include('partials.selected-blog-field')
            @endif

            {{-- 並びは、有効 → 設定値 → 次回実行 → 前回実行（D-103-02）。有効はトグルボタン（partials/toggle。D-219-01） --}}
            @if ($blogColumn !== null)
                <p>
                    @include('partials.toggle', ['toggle' => ['name' => 'enabled', 'checked' => (bool) $scheduleValues['enabled'], 'note' => $selectedBlog?->display_name ?? 'ブログが選ばれていません', 'label' => '有効（' . ($selectedBlog?->display_name ?? 'ブログが選ばれていません') . '）']])
                    @include('partials.tip', ['tip' => $blogTip])
                </p>
            @elseif ($scheduledTask['can_disable'])
                <p>
                    @include('partials.toggle', ['toggle' => ['name' => 'enabled', 'switch' => 'schedule', 'checked' => (bool) $scheduleValues['enabled']]])
                    @include('partials.tip', ['tip' => '外すと、定期実行をしません（画面「定期実行」の「即時実行」は使えます）。'])
                </p>
            @else
                {{-- 止められない定期実行（古い記録の削除）：有効のまま変えられない。送らない（保存の処理が、常に有効にする） --}}
                <p>
                    @include('partials.toggle', ['toggle' => ['noValue' => true, 'checked' => true, 'disabled' => true]])
                    @include('partials.tip', ['tip' => $scheduledTask['manual']
                        ? 'この定期実行は止められません（止めると、保存期間を過ぎた記録が削除されず、データベースが増え続けるため）。時刻は変えられます。'
                        : '有効・無効は、ブログごとに決めます。時刻は変えられます。'])
                </p>
            @endif

            {{-- その日の定期実行が全て終わった後に動くもの（after_all）は、時刻を変えられない。検証のため、決まった値を送る（保存しても使わない。D-71-09） --}}
            @if ($scheduledTask['after_all'] ?? false)
            <div class="modal-field" @if ($blogColumn === null && $scheduledTask['can_disable']) data-enabled-by="schedule" @endif>
                <span class="modal-label">いつ @include('partials.tip', ['tip' => "決まった時刻ではなく、その日に動く定期実行（毎日のものと、毎週のうちその曜日のもの）が全て終わった後に、続けて実行します。\n「今すぐ実行」で動かしたものは数えません。"])</span>
                毎日、その日の定期実行が全て終わった後
                <input type="hidden" name="frequency" value="daily">
                <input type="hidden" name="time" value="00:00">
            </div>
            @elseif (\App\Support\ScheduledTasks::isMonthly($taskKey))
            {{-- 毎月の定期実行（バックアップの作成）：毎月の日と時刻だけ変えられる（D-89） --}}
            <div class="modal-field" @if ($blogColumn === null && $scheduledTask['can_disable']) data-enabled-by="schedule" @endif>
                <span class="modal-label">いつ @include('partials.tip', ['tip' => '毎月のこの日の、この時刻（日本時間）に実行します（どの月にもある、1〜' . \App\Support\ScheduledTasks::MONTHDAY_MAX . '日から選びます）。'])</span>
                <span class="modal-controls">
                毎月
                <input type="hidden" name="frequency" value="monthly">
                <select name="monthday">
                    @for ($day = 1; $day <= \App\Support\ScheduledTasks::MONTHDAY_MAX; $day++)
                        <option value="{{ $day }}" @selected($scheduleValues['monthday'] === $day)>{{ $day }}日</option>
                    @endfor
                </select>
                <input type="time" name="time" value="{{ $scheduleValues['time'] }}" step="60" required>
                </span>
            </div>
            @else
            <div class="modal-field" @if ($blogColumn === null && $scheduledTask['can_disable']) data-enabled-by="schedule" @endif>
                <span class="modal-label">いつ @include('partials.tip', ['tip' => '毎日、または毎週の決まった曜日の、この時刻（日本時間）に実行します。'])</span>
                <span class="modal-controls">
                <select name="frequency" onchange="this.form.querySelector('.weekday').style.display = this.value === 'weekly' ? '' : 'none'">
                    <option value="daily" @selected($scheduleValues['frequency'] === 'daily')>毎日</option>
                    <option value="weekly" @selected($scheduleValues['frequency'] === 'weekly')>毎週</option>
                </select>
                <select name="weekday" class="weekday" @if ($scheduleValues['frequency'] !== 'weekly') style="display:none" @endif>
                    @foreach (\App\Support\ScheduledTasks::WEEKDAYS as $index => $weekday)
                        <option value="{{ $index }}" @selected($scheduleValues['weekday'] === $index)>{{ $weekday }}曜</option>
                    @endforeach
                </select>
                <input type="time" name="time" value="{{ $scheduleValues['time'] }}" step="60" required>
                </span>
            </div>
            @endif


            {{-- 次回実行と前回実行（D-63-06。ボタンの上） --}}
            @include('scheduled-tasks.run-info')

            <div
                class="blog-switch-actions"
            >

                {{-- 更新（ボタンの名前はモードで決める。D-100-02） --}}
                @include('partials.modal-submit', ['mode' => 'edit'])

                {{-- キャンセル --}}
                <button
                    type="button"
                    class="btn-secondary"
                    data-modal-close
                >
                    キャンセル
                </button>

            </div>

        </form>

    </div>

</div>
