<?php

namespace Tests\Feature;

use App\Enums\SyncTrigger;
use App\Jobs\RunScheduledTaskJob;
use App\Models\Blog;
use App\Models\BlogCredential;
use App\Models\ScheduledTaskRun;
use App\Models\User;
use App\Services\Schedule\ScheduledTaskService;
use App\Services\Sync\SyncService;
use App\Support\ScheduledTasks;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeWordPress;
use Tests\TestCase;

/**
 * 定期実行の確認・時刻の変更・今すぐ実行と、実行の記録（D-44）。
 */
class ScheduledTaskTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    /**
     * @return array<string, string> 定期実行の名前 => cron の式（UTC）
     */
    protected function registered(): array
    {
        $schedule = new Schedule();
        app(ScheduledTaskService::class)->register($schedule);

        return collect($schedule->events())->mapWithKeys(fn ($event) => [$event->description => $event->expression])->all();
    }

    public function test_settings_change_the_schedule_and_warn_about_order(): void
    {
        // 既定（日本時間 3:00 = UTC 18:00、月曜 6:45 = UTC 日曜 21:45）
        $events = $this->registered();
        $this->assertCount(12, $events);
        $this->assertSame('0 3 * * *', $events['blogs:sync']);
        $this->assertSame('45 6 * * 1', $events['affiliate:check-links']);
        // 毎月（バックアップの作成。毎月1日 5:10。D-89）
        $this->assertSame('10 5 1 * *', $events['backup:create']);

        // 画面「定期実行」（一覧）を、メニューの「設定 → 定期実行」から開く（D-180-01。以前はなくしていた。D-63-10）
        $this->assertSame(url('/scheduled-tasks'), route('scheduled-tasks.index'));
        $this->get(route('scheduled-tasks.index'))->assertOk()->assertDontSee('順番の注意');
        $this->get(route('home'))->assertOk()->assertDontSee('順番の注意');

        // 同期を 4:10 にし、WordPress の更新の確認を無効にする
        $this->put(route('scheduled-tasks.update', ['key' => 'blogs:sync']), ['frequency' => 'daily', 'time' => '04:10', 'enabled' => '1'])->assertSessionHasNoErrors();
        $this->put(route('scheduled-tasks.update', ['key' => 'wordpress:check-updates']), ['frequency' => 'daily', 'time' => '04:45'])->assertSessionHasNoErrors();
        // 古い記録の削除は、無効にしようとしても有効のまま
        $this->put(route('scheduled-tasks.update', ['key' => 'model:prune']), ['frequency' => 'weekly', 'weekday' => 0, 'time' => '02:00']);

        $events = $this->registered();
        $this->assertSame('10 4 * * *', $events['blogs:sync']);
        $this->assertArrayNotHasKey('wordpress:check-updates', $events);
        $this->assertSame('0 2 * * 0', $events['model:prune']);

        // Google の取得を、同期より前にすると注意が出る
        $this->put(route('scheduled-tasks.update', ['key' => 'google:fetch']), ['frequency' => 'daily', 'time' => '04:00', 'enabled' => '1'])
            ->assertSessionHasErrors('order');
        // 順番の注意は、設定のポップアップに出す
        $this->get(route('home'))->assertSee('順番の注意：「WordPress との同期」（04:10）が終わった後の時刻にしてください。');

        $this->put(route('scheduled-tasks.update', ['key' => 'blogs:sync']), ['frequency' => 'daily', 'time' => '25:00'])->assertSessionHasErrors('time');
    }

    public function test_runs_record_start_end_and_counts_including_queued_sync(): void
    {
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        BlogCredential::create(['blog_id' => $blog->id, 'username' => 'admin', 'secret' => 'secret']);
        $wp = new FakeWordPress();
        $wp->lists['users'] = [FakeWordPress::user(1)];
        $wp->lists['posts'] = [FakeWordPress::post(10), FakeWordPress::post(11)];
        $wp->install();
        app(SyncService::class)->run($blog, SyncTrigger::Initial);

        // 同期は Queue に登録し（テストでは同じ処理の中で動く）、同期が終わったときに記録を閉じる
        $run = app(ScheduledTaskService::class)->run('blogs:sync', 'scheduled', null, now()->startOfMinute());

        $this->assertSame('succeeded', $run->status);
        $this->assertNotNull($run->finished_at);
        $this->assertSame(0, $run->pending_jobs);
        $this->assertSame(1, $run->blog_count);
        $this->assertGreaterThanOrEqual(2, $run->processed_count);
        $this->assertSame(0, $run->changed_count);
        $this->assertStringContainsString('[同期を登録しました] https://blog.example.test', $run->output);
        $this->assertStringContainsString('[同期] https://blog.example.test：成功', $run->output);
        $this->assertNotNull($run->peak_memory_mb);

        // トップページの定期実行のパネルから、定期実行履歴へ（D-63-10。前回が失敗した定期実行があるとき）
        \App\Models\ScheduledTaskRun::create(['task_key' => 'google:fetch', 'trigger' => 'scheduled', 'status' => 'failed', 'started_at' => now(), 'finished_at' => now(), 'pending_jobs' => 0, 'error' => 'テスト']);
        // 前回が失敗した定期実行のお知らせは、お知らせの画面に出し、定期実行履歴へのリンクを付ける（D-74）
        $this->get(route('home'))->assertOk();
        $this->get(route('notices.index'))->assertSee('<a href="' . route('scheduled-tasks.runs') . '">定期実行履歴</a>', false);

        // 定期実行履歴（メニューの「履歴 → 定期実行履歴」）：定期実行ごとにしぼり込める（条件パネルの「内容」。選ぶ欄はメニューと同じ順。D-153-11）
        $this->get(route('home'))->assertSee('href="' . route('scheduled-tasks.runs') . '" >定期実行履歴</a>', false);
        $latest = ScheduledTaskRun::create(['task_key' => 'model:prune', 'trigger' => 'scheduled', 'status' => 'succeeded', 'started_at' => now()->addSecond(), 'processed_count' => 777]);
        $this->get(route('scheduled-tasks.runs', ['f' => ['base.task_key' => ['blogs:sync']]]))->assertOk()
            ->assertSee('<h1>定期実行履歴 ', false)
            ->assertSee('1年で削除します')
            ->assertSee('<label><input type="checkbox" name="f[base.task_key][]" value="blogs:sync" checked>WordPressとの同期 <span class="text-muted">blogs:sync</span></label>', false)
            ->assertSee('<tr><th>内容</th><td>WordPressとの同期</td></tr>', false)
            ->assertSee('<td data-label="処理" class="cell-num">' . $run->processed_count . '</td>', false)
            ->assertDontSee('>777</td>', false);
        $this->get(route('scheduled-tasks.runs'))->assertOk()->assertSee('<td data-label="処理" class="cell-num">777</td>', false)
            ->assertSee('最後の実行：' . \App\Support\DisplayTime::format($latest->started_at) . '（古い記録の削除 / ');
    }

    public function test_failure_message_not_in_utf8_is_recorded(): void
    {
        // 失敗の文言に UTF-8 でない文字列が入っても、定期実行の記録を失敗で閉じる（D-209-01）
        $run = ScheduledTaskRun::create(['task_key' => 'blogs:sync', 'trigger' => 'scheduled', 'status' => 'running', 'started_at' => now(), 'pending_jobs' => 1]);
        \Illuminate\Support\Facades\Context::add(ScheduledTaskService::CONTEXT_KEY, $run->id);

        try {
            app(ScheduledTaskService::class)->trackJob(function () {
                // 本番で起きた形：英字の DB のエラーの文言に、保存できなかった EUC-JP の値が入る
                throw new \RuntimeException("SQLSTATE[HY000]: General error: 1366 (SQL: insert values ('" . mb_convert_encoding('アクセス制限中です', 'EUC-JP', 'UTF-8') . "'))");
            });
        } finally {
            \Illuminate\Support\Facades\Context::forget(ScheduledTaskService::CONTEXT_KEY);
        }

        $run->refresh();
        $this->assertSame('failed', $run->status);
        $this->assertSame(0, $run->pending_jobs);
        $this->assertStringContainsString('アクセス制限中です', $run->error);

        // UTF-8 の日本語と混ざったものは見分けられないが、保存できる形にする
        $this->assertTrue(mb_check_encoding(\App\Support\Utf8Text::of('失敗：' . mb_convert_encoding('アクセス制限中です', 'EUC-JP', 'UTF-8')), 'UTF-8'));
    }

    public function test_detail_shows_history_of_the_task_only(): void
    {
        // 定期実行の詳細の一番下の「履歴」パネル：この定期実行の記録だけ（共通の一覧パネル。開始の新しい順。D-189-05）
        $old = ScheduledTaskRun::create(['task_key' => 'blogs:sync', 'trigger' => 'scheduled', 'status' => 'succeeded', 'started_at' => now()->subHour(), 'processed_count' => 111]);
        $new = ScheduledTaskRun::create(['task_key' => 'blogs:sync', 'trigger' => 'manual', 'status' => 'failed', 'started_at' => now(), 'processed_count' => 222, 'error' => '同期の失敗']);
        ScheduledTaskRun::create(['task_key' => 'model:prune', 'trigger' => 'scheduled', 'status' => 'succeeded', 'started_at' => now(), 'processed_count' => 777]);

        $response = $this->get(route('scheduled-tasks.show', ['key' => 'blogs:sync']))->assertOk();
        $this->assertSame([$new->id, $old->id], collect($response->viewData('history')->rows()->items())->pluck('__id')->all());
        $html = $response->getContent();
        preg_match('/<section class="panel list-panel" id="list-scheduled-task-detail-runs-panel">.*?<\/section>/s', $html, $panel);
        $this->assertNotEmpty($panel);
        // 「詳細」パネルの後の、一番下のパネル
        $this->assertGreaterThan(strpos($html, '<span class="panel-title-text">詳細</span>'), strpos($html, 'id="list-scheduled-task-detail-runs-panel"'));
        $this->assertStringContainsString('<span class="panel-title-text">履歴</span>', $panel[0]);
        $this->assertStringContainsString('<tr><th>定期実行</th><td>WordPressとの同期</td></tr>', $panel[0]);
        $this->assertStringContainsString('<p class="list-count">全 2件</p>', $panel[0]);
        $this->assertStringContainsString('<td data-label="処理" class="cell-num">222</td>', $panel[0]);
        $this->assertStringContainsString('同期の失敗', $panel[0]);
        $this->assertStringNotContainsString('>777</td>', $panel[0]);
        // 「内容」の列は置かない（この定期実行だけのため）。条件パネルは出さない
        $this->assertStringNotContainsString('>内容<', $panel[0]);
        $this->assertStringNotContainsString('name="f[base.task_key][]"', $html);
        // DB のアイコンは、この定期実行の記録で、BlogOS の DB の一覧を開く。表示項目の設定は、定期実行履歴一覧と分ける
        $this->assertStringContainsString(e(route('database.blogos-db.index', ['table' => 'scheduled_task_runs']) . '?' . http_build_query(['searched' => 1, 'f' => ['base.task_key' => 'blogs:sync']])), $panel[0]);
        $this->assertStringContainsString('action="' . route('list-settings.update', ['key' => 'scheduled-task-detail-runs']) . '"', $html);
        // 「前回実行」の欄の「定期実行履歴」のリンクはなくした（上のリンクに同じものがある）
        $this->assertSame(1, substr_count($html, '<a href="' . route('scheduled-tasks.runs') . '">定期実行履歴</a>'));
        $this->assertMatchesRegularExpression('/<tr><th>前回実行<\/th><td>(?:(?!<\/td>).)*<\/td><\/tr>/s', $html);
        preg_match('/<tr><th>前回実行<\/th><td>((?:(?!<\/td>).)*)<\/td><\/tr>/s', $html, $last);
        $this->assertStringNotContainsString('定期実行履歴', $last[1]);

        // 記録のない定期実行
        $this->get(route('scheduled-tasks.show', ['key' => 'backup:create']))->assertOk()
            ->assertSee('<tr><th>定期実行</th><td>' . \App\Support\ScheduledTasks::menuLabel('backup:create') . '</td></tr>', false)
            ->assertSee('記録はまだありません。');
    }

    public function test_failed_run_is_recorded_and_shown_on_dashboard(): void
    {
        Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        // 料金表の照合で、公式のページを読めない（コマンドは失敗で終わる）
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('', 500)]);

        $run = app(ScheduledTaskService::class)->run('ai:check-prices', 'scheduled');

        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('終了コード 1', $run->error);
        // お知らせは、トップページを開いたとき・定期実行が終わったときに記録し、お知らせの画面に出す（D-74）
        $this->get(route('notices.index'))->assertOk()->assertSee('前回が失敗した定期実行があります（OpenAI API料金表との同期）');

        // 26時間以上、定期実行が動いていなければ、cron の停止を知らせる
        ScheduledTaskRun::query()->update(['started_at' => now()->subHours(30)]);
        $this->get(route('home'))->assertOk();
        $this->get(route('notices.index'))->assertSee('26時間以上、定期実行が動いていません');
    }

    public function test_run_now_dispatches_job_except_for_paid_tasks(): void
    {
        Queue::fake();

        $this->post(route('scheduled-tasks.run', ['key' => 'model:prune']))->assertSessionHas('status');
        Queue::assertPushed(RunScheduledTaskJob::class, fn ($job) => $job->taskKey === 'model:prune');

        // 料金がかかる定期実行は、今すぐ実行できない
        $this->post(route('scheduled-tasks.run', ['key' => 'ai:auto-reevaluate']))->assertNotFound();

        // 実行中なら重ねない
        ScheduledTaskRun::create(['task_key' => 'google:inspect-index', 'trigger' => 'scheduled', 'status' => 'running', 'started_at' => now()]);
        $this->post(route('scheduled-tasks.run', ['key' => 'google:inspect-index']))->assertSessionHasErrors('run');
    }

    public function test_prune_counts_deleted_records(): void
    {
        $run = app(ScheduledTaskService::class)->run('model:prune', 'manual', auth()->id());

        $this->assertSame('succeeded', $run->status);
        $this->assertSame('manual', $run->trigger);
        $this->assertNotNull($run->duration_seconds);
    }
    public function test_sync_schedule_can_be_changed_from_menu_popup(): void
    {
        // 画面「定期実行」の「WordPressとの同期」の詳細の、「詳細」パネルの編集のアイコンで、ポップアップを開く。今すぐ実行のボタンはない（D-63・D-180-01）
        $html = $this->get(route('scheduled-tasks.show', ['key' => 'blogs:sync']))->assertOk()
            ->assertSee('data-modal-open="scheduled-blogs-sync-modal"', false)
            ->assertSee('id="scheduled-blogs-sync-modal"', false)
            ->getContent();
        preg_match('/id="scheduled-blogs-sync-modal".*?<\/form>/s', $html, $modal);
        $this->assertStringContainsString(route('scheduled-tasks.update', ['key' => 'blogs:sync']), $modal[0]);
        $this->assertStringContainsString('name="enabled"', $modal[0]);
        $this->assertStringNotContainsString('今すぐ実行</button>', $modal[0]);

        // 保存した後は、開いていた画面に戻る
        $this->from(route('drafts.index'))->put(route('scheduled-tasks.update', ['key' => 'blogs:sync']), ['_form' => 'scheduled-blogs-sync-modal', 'frequency' => 'daily', 'time' => '05:20'])
            ->assertRedirect(route('drafts.index'));
        $this->assertSame(['frequency' => 'daily', 'weekday' => null, 'monthday' => null, 'time' => '05:20', 'enabled' => false], app(\App\Services\Schedule\ScheduledTaskService::class)->setting('blogs:sync'));

        // 入力の誤りで戻ったときは、ポップアップを開いたままにする
        $this->from(route('home'))->put(route('scheduled-tasks.update', ['key' => 'blogs:sync']), ['_form' => 'scheduled-blogs-sync-modal', 'frequency' => 'daily', 'time' => '25:00']);
        $this->assertMatchesRegularExpression('/id="scheduled-blogs-sync-modal"[^>]*data-modal-autoopen/', $this->get(route('home'))->getContent());
    }
    public function test_menu_has_popups_for_scheduled_tasks(): void
    {
        // 定期実行ごとの設定のポップアップ（D-63）。どの画面にも置き、各定期実行の詳細の画面の編集のアイコンで開く（D-180-01）。
        // メニューの「設定 → 定期実行」の下の階層はなくした（押すと一覧の画面を開く）
        $html = $this->get(route('home'))->assertOk()->getContent();
        foreach (ScheduledTasks::MENU as $key) {
            $id = ScheduledTasks::modalId($key);
            $this->assertStringContainsString("id=\"{$id}\"", $html);
            $this->assertStringNotContainsString("data-modal-open=\"{$id}\"", $html, $key);
            $this->get(route('scheduled-tasks.show', ['key' => $key]))->assertOk()->assertSee("data-modal-open=\"{$id}\"", false);
        }
        // 記事の再評価は、専用のポップアップ（D-64）
        $this->assertMatchesRegularExpression('/id="scheduled-ai-auto-reevaluate-modal".*?<span class="modal-title-text">記事の再評価<\/span>/s', $html);
        // 題名に「（定期実行）」を付けず、モードのアイコンの右に定期実行のアイコンを出す（D-103-01）
        $this->assertStringNotContainsString('（定期実行）</span>', $html);
        $this->assertMatchesRegularExpression('/id="scheduled-affiliate-check-links-modal".*?<span class="modal-kind-icon" title="定期実行" aria-hidden="true">.*?<span class="modal-title-text">アフィリエイト提携先との同期<\/span>/s', $html);

        // 古い記録の削除：有効は、有効のまま変えられない（送らない）。有効はトグルボタン（D-219-01）
        preg_match('/id="scheduled-model-prune-modal".*?<\/form>/s', $html, $prune);
        $this->assertStringContainsString('<input type="checkbox" class="toggle-input" role="switch" aria-label="有効" checked disabled><span class="toggle-track" aria-hidden="true"><span class="toggle-on">有効</span><span class="toggle-off">無効</span><span class="toggle-knob"></span></span></label>', $prune[0]);
        $this->assertStringNotContainsString('name="enabled"', $prune[0]);
        $this->assertStringContainsString('この定期実行は止められません', $prune[0]);

        // 時刻は変えられ、有効のまま
        $this->put(route('scheduled-tasks.update', ['key' => 'model:prune']), ['_form' => 'scheduled-model-prune-modal', 'frequency' => 'daily', 'time' => '02:30'])->assertSessionHasNoErrors();
        $this->assertSame(['frequency' => 'daily', 'weekday' => null, 'monthday' => null, 'time' => '02:30', 'enabled' => true], app(\App\Services\Schedule\ScheduledTaskService::class)->setting('model:prune'));
    }

    public function test_material_check_popup_saves_time_and_blog_setting(): void
    {
        $blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);

        // 画面「定期実行」の一覧の「アフィリエイト提携先との同期」の下に「教材情報の同期」（教材の定期チェック）。有効は、選択中のブログの設定（D-63-03・D-63-25・D-180-01）
        $this->assertMatchesRegularExpression('/>OpenAI API料金表との同期<\/a>.*?>アフィリエイト提携先との同期<\/a>.*?>教材情報の同期<\/a>/s', $this->get(route('scheduled-tasks.index'))->assertOk()->getContent());
        $html = $this->get(route('home'))->assertOk()->getContent();
        preg_match('/id="scheduled-materials-check-modal".*?<\/form>/s', $html, $modal);
        $this->assertStringContainsString(route('scheduled-tasks.update-blog', ['key' => 'materials:check']), $modal[0]);
        // 有効はトグルボタン。隣に「有効」の文字は出さず、ブログの名前を括弧なしで出す（D-219-01）
        $this->assertStringContainsString('aria-label="有効（Example Blog）" name="enabled" value="1"><span class="toggle-track" aria-hidden="true">', $modal[0]);
        $this->assertStringContainsString('<span class="toggle-note">Example Blog</span></label>', $modal[0]);


        // いつと、ブログの有効を保存する。保存した後は、開いていた画面に戻る
        $this->from(route('drafts.index'))->put(route('scheduled-tasks.update-blog', ['key' => 'materials:check']), [
            'selected_blog_id' => $blog->id, '_form' => 'scheduled-materials-check-modal', 'frequency' => 'daily', 'time' => '07:10', 'enabled' => '1',
        ])->assertRedirect(route('drafts.index'))->assertSessionHas('status', fn ($status) => str_contains($status, 'Example Blog：有効'));
        $this->assertSame('07:10', app(ScheduledTaskService::class)->setting('materials:check')['time']);
        $this->assertTrue(app(\App\Repositories\BlogAiSettingRepository::class)->forBlog($blog)->material_check_enabled);

        // AIの設定を保存しても、教材の定期チェックは変わらない
        $this->put(route('ai.settings.update'), ['selected_blog_id' => $blog->id, 'auto_model' => 'gpt-6-luna', 'auto_reasoning_effort' => 'medium',
            'auto_revision_model' => 'gpt-6-luna', 'auto_revision_reasoning_effort' => 'medium'])->assertSessionHasNoErrors();
        $this->assertTrue(app(\App\Repositories\BlogAiSettingRepository::class)->forBlog($blog)->material_check_enabled);

        // 無効にする
        $this->put(route('scheduled-tasks.update-blog', ['key' => 'materials:check']), ['selected_blog_id' => $blog->id, 'frequency' => 'daily', 'time' => '07:10']);
        $this->assertFalse(app(\App\Repositories\BlogAiSettingRepository::class)->forBlog($blog)->material_check_enabled);
    }

    public function test_popups_show_next_and_last_run(): void
    {
        // WordPress との同期は前回あり（件数とリンクは出さない）、Google との同期は無効、古い記録の削除はまだ実行していない（D-63-06）
        ScheduledTaskRun::create(['task_key' => 'blogs:sync', 'trigger' => 'scheduled', 'status' => 'succeeded', 'started_at' => now()->subHour(),
            'finished_at' => now()->subHour()->addSeconds(95), 'duration_seconds' => 95, 'processed_count' => 120, 'changed_count' => 3]);
        $this->put(route('scheduled-tasks.update', ['key' => 'google:fetch']), ['frequency' => 'daily', 'time' => '05:00']);

        $html = $this->get(route('home'))->assertOk()->getContent();
        $popup = fn (string $id) => preg_match('/id="' . $id . '".*?<\/form>/s', $html, $m) ? $m[0] : '';

        $sync = $popup('scheduled-blogs-sync-modal');
        $this->assertMatchesRegularExpression('/次回実行：<\/span>\d{4}\/\d{2}\/\d{2} 03:00:00/', $sync);
        $this->assertMatchesRegularExpression('/前回実行：<\/span>\s*<span\s*>成功<\/span>\s*（\d{4}\/\d{2}\/\d{2} \d{2}:\d{2}:\d{2} 開始 \/ 1分35秒）/u', $sync);
        $this->assertStringNotContainsString('処理 120件', $sync);
        $this->assertStringNotContainsString('記録を見る', $sync);

        $this->assertStringContainsString('次回実行：</span>無効', $popup('scheduled-google-fetch-modal'));
        $this->assertStringContainsString('まだ実行していません', $popup('scheduled-model-prune-modal'));
        // その日の定期実行が全て終わった後に動くもの（D-71-09）
        $this->assertStringContainsString('次回実行：</span>その日の定期実行が全て終わった後', $popup('scheduled-database-measure-usage-modal'));
        // 上にラベル「いつ」、下に値（D-99-01）
        $this->assertMatchesRegularExpression('/<span class="modal-label">いつ .*?<\/span>\s*毎日、その日の定期実行が全て終わった後/su', $popup('scheduled-database-measure-usage-modal'));
        // 記事の再評価（専用のポップアップ）にも出す
        $this->assertStringContainsString('<span class="modal-info-label">次回実行：</span>', $popup('scheduled-ai-auto-reevaluate-modal'));
    }

    public function test_popups_put_enabled_first_and_switch_settings_by_it(): void
    {
        \App\Models\Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $html = $this->get(route('home'))->assertOk()->getContent();
        $popup = fn (string $id) => preg_match('/id="' . $id . '".*?<\/form>/s', $html, $m) ? $m[0] : '';

        // 並びは、有効 → 設定値（いつ） → 次回実行 → 前回実行（D-103-02）。有効を外すと「いつ」を押せない（D-103-03）
        $sync = $popup('scheduled-blogs-sync-modal');
        $this->assertMatchesRegularExpression('/name="enabled" value="1" data-enable-switch="schedule".*?<div class="modal-field"\s+data-enabled-by="schedule"\s*>\s*<span class="modal-label">いつ.*?次回実行：.*?前回実行：/s', $sync);

        // 有効をブログごとに決めるもの（教材情報の同期）・止められないもの（古い記録の削除）は、時刻が全ブログ共通のため切り替えない
        foreach (['scheduled-materials-check-modal', 'scheduled-model-prune-modal'] as $id) {
            $this->assertStringNotContainsString('data-enable-switch', $popup($id));
            $this->assertStringNotContainsString('data-enabled-by', $popup($id));
            $this->assertMatchesRegularExpression('/有効.*?<span class="modal-label">いつ/s', $popup($id));
        }

        // 記事の再評価：有効 → いつ（押せるまま） → モデル・推論の深さ・編集案の作成（有効のときだけ） → その下（編集案の作成も有効のときだけ）（D-103-04）
        $reevaluate = $popup('scheduled-ai-auto-reevaluate-modal');
        $this->assertMatchesRegularExpression('/data-enable-switch="reevaluation".*?<div class="modal-field">\s*<span class="modal-label">いつ'
            . '.*?data-enabled-by="reevaluation">\s*<span class="modal-label">モデル.*?data-enabled-by="reevaluation">\s*<span class="modal-label">推論の深さ'
            . '.*?<p class="modal-label" data-enabled-by="reevaluation">\s*診断の後の編集案の作成.*?<p data-enabled-by="reevaluation">.*?name="auto_revision_enabled" value="1" data-enable-switch="revision"/s', $reevaluate);
        $this->assertSame(4, substr_count($reevaluate, 'data-enabled-by="revision"'));
        // モデルと推論の深さ（2組）・改修範囲と改修の繰り返しは、左右に並べる（D-104-01）
        $this->assertSame(3, substr_count($reevaluate, '<div class="modal-field-row">'));
        foreach (['auto_model.*?auto_reasoning_effort', 'auto_revision_model.*?auto_revision_reasoning_effort', 'auto_revision_scope.*?auto_revision_max_rounds'] as $pair) {
            $this->assertMatchesRegularExpression('/<div class="modal-field-row">(?:(?!<\/div>).)*?name="' . str_replace('.*?', '"(?:(?!<\/div>).)*?name="', $pair) . '"/s', $reevaluate);
        }
        foreach (['auto_revision_model', 'auto_revision_reasoning_effort', 'auto_revision_scope', 'auto_revision_max_rounds'] as $name) {
            $this->assertMatchesRegularExpression('/data-enabled-by="revision">\s*<span class="modal-label">[^<]*(?:<span[^>]*>.*?<\/span>\s*)?<\/span>\s*<select name="' . $name . '"/s', $reevaluate);
        }

        // 編集案の作成のモデル・推論の深さも、品質診断と同じ書き方（料金・「none（推論なし）」・モデルで選べない推論の深さ。D-105-01）
        foreach (['diagnosis' => ['auto_model', 'auto_reasoning_effort'], 'revision' => ['auto_revision_model', 'auto_revision_reasoning_effort']] as $pair => [$model, $effort]) {
            $this->assertMatchesRegularExpression('/<select name="' . $model . '" data-model="' . $pair . '">\s*<option value="gpt-6-luna" data-efforts="none,low,medium,high"[^>]*>gpt-6-luna（入力 \$[\d.]+ \/ 出力 \$[\d.]+）<\/option>/', $reevaluate);
            $this->assertMatchesRegularExpression('/<select name="' . $effort . '" data-effort="' . $pair . '">\s*<option value="none"[^>]*>none（推論なし）<\/option>/', $reevaluate);
        }
        // モデルで選べない推論の深さを選べなくするのは、全画面で共通の JavaScript（layouts/header。D-105-02）
        $this->assertStringContainsString("document.querySelectorAll('select[data-model]').forEach(function (model) {", $html);

        // 押せなくした欄も、送るときに押せる状態に戻して送る（layouts/header の JavaScript）
        // （初めから押せない欄は戻さない。D-107）
        $this->assertStringContainsString("form.querySelectorAll('[data-enabled-by]').forEach((area) => switchableFields(area).forEach((field) => { field.disabled = false; }));", $html);
    }

    public function test_list_and_detail_screens_run_now_with_confirm_popup(): void
    {
        Queue::fake();
        $all = ['WordPressとの同期', 'WordPressの更新確認', 'Googleとの同期', 'Googleのインデックス確認', 'PageSpeed Insightsとの同期', 'OpenAI API料金表との同期', 'アフィリエイト提携先との同期', '教材情報の同期', '記事の再評価', '古い記録の削除', 'DBの使用量の計算', 'サーバー環境の点検', 'バックアップの作成'];

        // メニューの「設定 → 定期実行」は、画面「定期実行」（一覧）を開く。下の階層と「即時実行」のメニューはなくした（D-180-01・D-180-02）
        $home = $this->get(route('home'))->assertOk()->getContent();
        $this->assertStringContainsString('<li><a href="' . route('scheduled-tasks.index') . '" >定期実行</a></li>', $home);
        $this->assertStringNotContainsString('>即時実行</summary>', $home);
        $this->assertStringNotContainsString('>定期実行</summary>', $home);
        $this->assertStringNotContainsString('data-menu-post', $home);
        $this->assertStringNotContainsString('window.confirm', $home);

        // 一覧：13個を、メニューの以前の順（ScheduledTasks::MENU）で、共通の一覧の表に出す（全○件・見出しで並べ替え。D-177-01）
        $html = $this->get(route('scheduled-tasks.index'))->assertOk()->getContent();
        $this->assertStringContainsString('<h1>定期実行 ', $html);
        $this->assertStringContainsString('全 13件', $html);
        preg_match_all('/<td data-label="定期実行" class="[^"]*"><a href="[^"]+">([^<]+)<\/a><\/td>/', $html, $labels);
        $this->assertSame($all, $labels[1]);
        $this->assertStringContainsString('<a href="' . route('scheduled-tasks.show', ['key' => 'blogs:sync']) . '">WordPressとの同期</a>', $html);
        $this->assertMatchesRegularExpression('/<th class="list-sortable"><a [^>]*>定期実行<span class="list-sort-icon" aria-label="昇順">↑<\/span><\/a><\/th>/', $html);
        // 列の名前は「有効 / 無効」「操作」（D-219-02。以前は「有効」「即時実行」）。この2列は、折り返さない一番狭い幅（list-col-toggle・list-col-actions）
        foreach (['有効 / 無効', 'いつ', '次回実行', '前回実行', '操作'] as $heading) {
            $this->assertMatchesRegularExpression('/<th( class="[^"]*")?(><a [^>]*)?>' . preg_quote($heading, '/') . '</', $html, $heading);
        }
        $this->assertMatchesRegularExpression('/<th class="list-sortable list-col-toggle"><a [^>]*>有効 \/ 無効<\/a><\/th>/', $html);
        $this->assertStringContainsString('<th class="list-col-actions">操作</th>', $html);
        // 有効 / 無効の値は、トグルボタンの形（見るだけ）。止められないものは「止められません」を、括弧なしで下の行に（D-219-01）
        $this->assertStringContainsString('<td data-label="有効 / 無効" class="list-col-toggle"><span class="toggle-track is-on" aria-hidden="true">', $html);
        $this->assertMatchesRegularExpression('/>古い記録の削除<\/a><\/td>\s*<td data-label="有効 \/ 無効" class="list-col-toggle"><span class="toggle-track is-on".*?<span class="visually-hidden" data-toggle-word>有効<\/span><span class="text-muted toggle-state-note">止められません<\/span>/s', $html);
        // 右端の「即時実行」：今すぐ実行できるもの（11個）は、確認のポップアップを開くボタン。料金がかかる2つは「-」
        $this->assertSame(11, substr_count($html, '-run-modal">即時実行</button>'));
        $this->assertSame(11, substr_count($html, 'class="blog-switch-modal site-modal schedule-run-modal"'));
        $this->assertMatchesRegularExpression('/>記事の再評価<\/a><\/td>.*?<td data-label="操作" class="list-col-actions">\s*-\s*<\/td>/s', $html);
        $this->assertStringContainsString('<button type="button" class="btn-secondary" data-modal-open="scheduled-wordpress-check-updates-run-modal">即時実行</button>', $html);
        $this->assertStringNotContainsString('id="scheduled-ai-auto-reevaluate-run-modal"', $html);
        // 一覧には編集のアイコンを出さない
        $this->assertStringNotContainsString('panel-icon-edit', $html);

        // 確認のポップアップ：ほかのポップアップと同じ形。題名の左にアイコンは付けない（モードを付けない。D-180-03）。
        // 「今すぐ実行しますか？」と、定期実行・内容の2列の表。送るボタンは BlogOS のアイコン
        preg_match('/<div\s+id="scheduled-wordpress-check-updates-run-modal"\s+class="blog-switch-modal site-modal schedule-run-modal"\s*>.*?<\/form>/s', $html, $modal);
        $this->assertNotEmpty($modal);
        $this->assertStringNotContainsString('data-modal-mode', $modal[0]);
        $this->assertStringNotContainsString('modal-kind-icon', $modal[0]);
        $this->assertStringContainsString('<span class="modal-title-text">即時実行</span>', $modal[0]);
        $this->assertStringContainsString('<p>今すぐ実行しますか？</p>', $modal[0]);
        $this->assertStringContainsString('<tr><th>定期実行</th><td>WordPressの更新確認</td></tr>', $modal[0]);
        $this->assertStringContainsString('<tr><th>内容</th><td>' . e(ScheduledTasks::get('wordpress:check-updates')['description']) . '</td></tr>', $modal[0]);
        $this->assertStringNotContainsString('次回実行', $modal[0]);
        $this->assertStringNotContainsString('定期実行履歴', $modal[0]);
        $url = route('scheduled-tasks.run', ['key' => 'wordpress:check-updates']);
        $this->assertStringContainsString('action="' . $url . '"', $modal[0]);
        $this->assertMatchesRegularExpression('/<button type="submit"><span class="button-icon" data-button-icon="blogos"[^>]*>.*?<\/span>即時実行<\/button>/s', $modal[0]);

        // 詳細：「詳細」パネルに2列の表（パネルの幅いっぱい）。編集のアイコンで設定のポップアップ、表の下の右端に「即時実行」
        $detail = $this->get(route('scheduled-tasks.show', ['key' => 'wordpress:check-updates']))->assertOk()->getContent();
        $this->assertStringContainsString('<h1>定期実行：WordPressの更新確認</h1>', $detail);
        $this->assertStringContainsString('<a href="' . route('scheduled-tasks.index') . '">定期実行</a> / <a href="' . route('scheduled-tasks.runs') . '">定期実行履歴</a>', $detail);
        $this->assertStringContainsString('<table class="data detail-table" style="width:100%;">', $detail);
        preg_match_all('/<tr><th>([^<]+)<\/th><td>/', explode('id="list-scheduled-task-detail-runs-panel"', explode('<section class="panel">', $detail, 2)[1], 2)[0], $rows);
        $this->assertSame(['定期実行', '内容', '有効 / 無効', 'いつ', '次回実行', '前回実行', '数える件数', '即時実行'], $rows[1]);
        $this->assertStringContainsString('data-modal-open="scheduled-wordpress-check-updates-modal"', $detail);
        $this->assertMatchesRegularExpression('/<div class="panel-actions">\s*<button type="button" class="btn-secondary" data-modal-open="scheduled-wordpress-check-updates-run-modal">即時実行<\/button>/', $detail);
        $this->assertStringContainsString('id="scheduled-wordpress-check-updates-run-modal"', $detail);

        // 料金がかかるものの詳細：「即時実行」のボタンとポップアップはない
        $paid = $this->get(route('scheduled-tasks.show', ['key' => 'ai:auto-reevaluate']))->assertOk()->getContent();
        $this->assertStringContainsString('<tr><th>即時実行</th><td>できない（料金がかかるため。定期実行だけで動きます）</td></tr>', $paid);
        $this->assertStringNotContainsString('-run-modal', $paid);
        $this->get(route('scheduled-tasks.show', ['key' => 'unknown:task']))->assertNotFound();

        // 送ると、開いていた画面に戻り、Queue に登録する
        $this->from(route('scheduled-tasks.index'))->post($url)->assertRedirect(route('scheduled-tasks.index'))
            ->assertSessionHas('status', fn ($status) => str_contains($status, '「WordPressの更新確認」を Queue に登録しました'));
        Queue::assertPushed(RunScheduledTaskJob::class, fn ($job) => $job->taskKey === 'wordpress:check-updates');

        // 実行中なら、開いていた画面に理由を出す
        ScheduledTaskRun::create(['task_key' => 'wordpress:check-updates', 'trigger' => 'manual', 'status' => 'running', 'started_at' => now()]);
        $this->from(route('scheduled-tasks.show', ['key' => 'wordpress:check-updates']))->post($url)->assertRedirect(route('scheduled-tasks.show', ['key' => 'wordpress:check-updates']));
        $this->get(route('scheduled-tasks.show', ['key' => 'wordpress:check-updates']))->assertSee('は実行中です。終わってから実行してください。');
    }
}
