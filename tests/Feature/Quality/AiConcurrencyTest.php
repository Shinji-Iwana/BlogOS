<?php

namespace Tests\Feature\Quality;

use App\Enums\AiBatchItemStatus;
use App\Enums\AiGenerationStatus;
use App\Enums\AiMode;
use App\Jobs\GenerateImageJob;
use App\Jobs\RunAiApiJob;
use App\Jobs\RunAiBatchItemJob;
use App\Models\AiBatchItem;
use App\Models\AiGeneration;
use App\Models\ArticleEvaluation;
use App\Models\Blog;
use App\Models\Post;
use App\Models\User;
use App\Repositories\AiBatchRepository;
use App\Repositories\AiGenerationRepository;
use App\Services\Ai\AiApiPolicy;
use App\Services\Ai\AiBatchService;
use App\Services\Ai\AiRunService;
use App\Services\Ai\AiTargetLock;
use App\Services\Ai\AiTokenBudget;
use App\Services\Quality\QualityStandardLoader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * AI を2本で同時に動かす（D-164-01）と、1分あたりのトークン数の上限に当たらないよう送る前に見積もって待つ（D-164-02）
 */
class AiConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected Blog $blog;

    protected Post $post;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.openai.key' => 'sk-test-key', 'blogos.ai.api.monthly_budget_usd' => 10]);
        Http::preventStrayRequests();

        $this->blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true, 'quality_profile' => 'si-note']);
        $this->post = Post::create([
            'blog_id' => $this->blog->id, 'wordpress_id' => 100, 'title_raw' => 'PHP入門', 'status' => 'publish',
            'content_raw' => '<p>本文</p>', 'link' => 'https://blog.example.test/php/100.html', 'normalized_path' => '/php/100.html',
            'wordpress_modified_gmt' => '2026-09-01 00:00:00',
        ]);
        $this->actingAs(User::factory()->create());
    }

    protected function diagnosisOutput(): string
    {
        $standard = app(QualityStandardLoader::class)->load('si-note');
        $judgments = fn (array $keys) => array_map(fn () => ['judgment' => '△', 'comment' => '一部不足'], array_flip($keys));

        return json_encode(['required' => $judgments(array_keys($standard->required)), 'items' => $judgments(array_keys($standard->items)), 'summary' => '要改善'], JSON_UNESCAPED_UNICODE);
    }

    protected function response(string $text, array $headers = []): \GuzzleHttp\Promise\PromiseInterface
    {
        return Http::response([
            'id' => 'resp_1', 'status' => 'completed', 'model' => 'gpt-6-luna',
            'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $text]]]],
            'usage' => ['input_tokens' => 20000, 'input_tokens_details' => ['cached_tokens' => 0], 'output_tokens' => 10000, 'output_tokens_details' => ['reasoning_tokens' => 1000]],
        ], 200, $headers);
    }

    public function test_output_limit_is_per_mode(): void
    {
        $policy = app(AiApiPolicy::class);

        $this->assertSame(30000, $policy->maxOutputTokens(AiMode::Revision));
        $this->assertSame(16000, $policy->maxOutputTokens(AiMode::QualityDiagnosis));
        $this->assertSame(4000, $policy->maxOutputTokens(AiMode::ManagementSuggestion));
        // 実行モードごとの上限がなければ、共通の上限
        config(['blogos.ai.api.max_output_tokens_by_mode.revision' => null]);
        $this->assertSame(48000, $policy->maxOutputTokens(AiMode::Revision));
        $this->assertSame(48000, $policy->maxOutputTokens());
    }

    public function test_budget_waits_until_the_last_minute_has_room(): void
    {
        Sleep::fake(syncWithCarbon: true);
        config(['blogos.ai.api.rate_limit.tokens_per_minute' => 100000, 'blogos.ai.api.rate_limit.safety' => 0.8]);
        $budget = app(AiTokenBudget::class);

        // 見込み：入力の文字数 × 0.65 ＋ 出力の上限（＋ Web検索の分）
        $this->assertSame(650 + 30000, $budget->estimate(str_repeat('あ', 1000), 30000));
        $this->assertSame(650 + 8000 + 50000, $budget->estimate(str_repeat('あ', 1000), 8000, webSearch: true));

        // 上限の80%（80,000）までは待たずに送る
        $this->assertSame(0, $budget->reserve('gpt-6-luna', 50000));
        $this->travel(20)->seconds();
        $this->assertSame(0, $budget->reserve('gpt-6-luna', 30000));
        $this->assertSame(80000, $budget->used('gpt-6-luna'));
        // モデルが違えば、別に数える
        $this->assertSame(0, $budget->reserve('gpt-6-sol', 70000));

        // 超えるなら、最も古い記録が1分を過ぎるまで（あと40秒）待つ
        $this->assertSame(40, $budget->reserve('gpt-6-luna', 10000));
        Sleep::assertSequence([Sleep::for(40)->seconds()]);
        $this->assertSame(40000, $budget->used('gpt-6-luna'));
    }

    public function test_budget_sends_after_the_wait_limit_and_alone_even_if_large(): void
    {
        Sleep::fake();
        config(['blogos.ai.api.rate_limit.tokens_per_minute' => 100000, 'blogos.ai.api.rate_limit.max_wait' => 90]);
        $budget = app(AiTokenBudget::class);

        // 何も送っていなければ、1回で上限を超える見込みでも送る（待っても空かないため）
        $this->assertSame(0, $budget->reserve('gpt-6-luna', 150000));
        // 時刻が進まなくても、待つ時間の合計の上限（90秒）で送る
        $this->assertSame(90, $budget->reserve('gpt-6-luna', 10000));
        Sleep::assertSequence([Sleep::for(60)->seconds(), Sleep::for(30)->seconds()]);
    }

    public function test_api_run_uses_mode_limit_records_the_header_limit_and_waits_before_starting(): void
    {
        Sleep::fake(syncWithCarbon: true);
        config(['blogos.ai.api.rate_limit.tokens_per_minute' => 100000]);
        Http::fake(['api.openai.com/v1/responses' => $this->response($this->diagnosisOutput(), ['x-ratelimit-limit-tokens' => '400000'])]);

        // 直近1分に、ほかの処理が上限近くまで送っている
        app(AiTokenBudget::class)->reserve('gpt-6-luna', 70000);

        $generation = app(AiRunService::class)->start(AiMode::QualityDiagnosis, $this->blog, $this->post, null, [], null, null, \App\Enums\AiExecutionMethod::Api, 'gpt-6-luna', 'medium', runApiNow: true);

        $this->assertSame(AiGenerationStatus::Succeeded, $generation->status);
        Http::assertSent(fn (Request $request) => $request['max_output_tokens'] === 16000);
        // 1分が過ぎるまで待ってから送った（待っている間は、始めた日時を入れない）
        Sleep::assertSequence([Sleep::for(60)->seconds()]);
        $this->assertTrue($generation->started_at->greaterThanOrEqualTo($generation->created_at->addSeconds(60)));
        // 応答の見出しの上限を、次から使う
        $this->assertSame(400000, app(AiTokenBudget::class)->limit('gpt-6-luna'));
    }

    public function test_ai_jobs_go_to_the_ai_queue(): void
    {
        Queue::fake();

        RunAiApiJob::dispatch(1);
        RunAiBatchItemJob::dispatch(1);
        GenerateImageJob::dispatch(1);

        Queue::assertPushedOn('ai', RunAiApiJob::class);
        Queue::assertPushedOn('ai', RunAiBatchItemJob::class);
        Queue::assertPushedOn('ai', GenerateImageJob::class);
    }

    public function test_revision_of_the_same_article_is_postponed_while_another_runs(): void
    {
        Http::fake(['api.openai.com/v1/responses' => $this->response("=== タイトル ===\nPHP入門\n=== 本文 ===\n<p>改修した本文</p>")]);
        $attributes = [
            'blog_id' => $this->blog->id, 'post_id' => $this->post->id, 'purpose' => 'revision', 'execution_method' => 'api', 'model' => 'gpt-6-luna',
            'reasoning_effort' => 'medium', 'template_key' => 'x', 'template_version' => '1', 'input' => '=== 本文 ===', 'status' => 'running',
        ];
        $generation = AiGeneration::create($attributes);

        // 同じ記事の改修が動いている（もう1本が lock を持っている）
        $other = Cache::lock(AiTargetLock::key(AiMode::Revision, $this->post->id, null), 600);
        $this->assertTrue($other->get());

        $job = (new RunAiApiJob($generation->id))->withFakeQueueInteractions();
        $job->handle(app(AiGenerationRepository::class), app(AiRunService::class));
        $job->assertReleased(AiTargetLock::RETRY_DELAY);
        Http::assertNothingSent();
        $this->assertNull($generation->fresh()->started_at);

        // 終われば、動く
        $other->release();
        $job = (new RunAiApiJob($generation->id))->withFakeQueueInteractions();
        $job->handle(app(AiGenerationRepository::class), app(AiRunService::class));
        $job->assertNotReleased();
        Http::assertSentCount(1);

        // まとめて実行の記事も、同じ記事の改修が動いている間は実行せず、Job が後に回す
        $this->assertTrue($other->get());
        Queue::fake();
        app(AiBatchService::class)->start($this->blog, AiMode::Revision, \App\Enums\AiBatchTrigger::Manual, \App\Enums\AiBatchTarget::All,
            [['article' => $this->post, 'reason' => null]], 'gpt-6-luna', 'medium', ['revision_scope' => 'minor'], null);
        $job = (new RunAiBatchItemJob(AiBatchItem::sole()->id))->withFakeQueueInteractions();
        $job->handle(app(AiBatchRepository::class), app(AiBatchService::class));
        $job->assertReleased(AiTargetLock::RETRY_DELAY);
        $this->assertSame(AiBatchItemStatus::Pending, AiBatchItem::sole()->status);
        $other->release();

        // 改修以外（品質診断など）は lock を取らない
        $this->assertNull(AiTargetLock::key(AiMode::QualityDiagnosis, $this->post->id, null));
        $this->assertSame('blogos:ai:target:draft:5', AiTargetLock::key(AiMode::Revision, null, null, 5));
    }

    public function test_batch_revision_item_is_finished_only_after_the_draft_is_diagnosed(): void
    {
        $standard = app(QualityStandardLoader::class)->load('si-note');
        ArticleEvaluation::create([
            'blog_id' => $this->blog->id, 'post_id' => $this->post->id, 'evaluator_type' => 'ai', 'score' => 60,
            'evaluated_wordpress_modified_gmt' => $this->post->wordpress_modified_gmt, 'inbound_link_count' => 0,
            'quality_common_version' => $standard->commonVersion, 'quality_profile' => 'si-note', 'quality_profile_version' => $standard->profileVersion,
        ]);

        // 改修の後の診断を送るとき、記事はまだ「実行中」（終わったことにすると、もう1本がまとめて実行を完了にし、次の回の対象から漏れるため）
        $statusWhileDiagnosing = null;
        Http::fake(['api.openai.com/v1/responses' => function (Request $request) use (&$statusWhileDiagnosing) {
            if (str_contains($request['input'], '=== 本文 ===')) {
                return $this->response("=== タイトル ===\nPHP入門\n=== 本文 ===\n<p>改修した本文</p>");
            }
            $statusWhileDiagnosing = AiBatchItem::sole()->status;

            return $this->response($this->diagnosisOutput());
        }]);

        Queue::fake();
        $batch = app(AiBatchService::class)->start($this->blog, AiMode::Revision, \App\Enums\AiBatchTrigger::Manual, \App\Enums\AiBatchTarget::All,
            [['article' => $this->post, 'reason' => null]], 'gpt-6-luna', 'medium', ['revision_scope' => 'minor'], null);
        app(AiBatchService::class)->runItem(app(AiBatchRepository::class)->findItem(AiBatchItem::sole()->id));

        $this->assertSame(AiBatchItemStatus::Running, $statusWhileDiagnosing);
        $item = AiBatchItem::sole();
        $this->assertSame(AiBatchItemStatus::Succeeded, $item->status);
        $this->assertNotNull($item->diagnosis_generation_id);
        $this->assertSame(\App\Enums\AiBatchStatus::Completed, $batch->fresh()->status);
    }
}
