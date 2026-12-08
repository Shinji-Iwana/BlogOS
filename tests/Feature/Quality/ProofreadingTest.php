<?php

namespace Tests\Feature\Quality;

use App\Enums\AiBatchTarget;
use App\Enums\AiBatchTrigger;
use App\Enums\AiExecutionMethod;
use App\Enums\AiGenerationStatus;
use App\Enums\AiMode;
use App\Models\AiBatchItem;
use App\Models\AiGeneration;
use App\Models\ArticleDraft;
use App\Models\ArticleEvaluation;
use App\Models\Blog;
use App\Models\Post;
use App\Models\RevisionFinding;
use App\Models\User;
use App\Repositories\AiBatchRepository;
use App\Services\Ai\AiBatchService;
use App\Services\Ai\AiOutputParser;
use App\Services\Ai\AiRunService;
use App\Services\Quality\ArticleStructureChecker;
use App\Services\Quality\QualityStandardLoader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * 検閲（D-164-04）：執筆の後に、BlogOS の確認（部品の並び・補足の位置など）と AI の検閲を行い、指摘があれば指摘を渡して改修し直す
 */
class ProofreadingTest extends TestCase
{
    use RefreshDatabase;

    protected Blog $blog;

    protected Post $post;

    /**
     * html-rules.md の並びどおりの本文
     */
    protected const GOOD = '<div class="point-box"><h2>この記事で分かること</h2><ul><li>DOMの基本</li></ul></div>'
        . '<p class="info-as-of">この記事は、2026年12月時点の公式ドキュメントに基づいています。</p>'
        . '<p>導入です。</p><h2>DOMとは</h2><p>DOM は、ページの中身を読み書きする仕組みです。</p>'
        . '<div class="supplement-box"><strong>補足：DOMとは？</strong><br>ページの設計図のようなものです。</div>'
        . '<div class="faq-box"><h2>よくある質問（FAQ）</h2></div>'
        . '<div class="summary-box"><h2>まとめ</h2><ul><li>DOMの基本</li></ul></div>'
        . '<div class="next-article-box"><h2>次に読むべき記事</h2></div><div class="related-box"><h2>関連記事</h2></div>';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.openai.key' => 'sk-test-key', 'blogos.ai.api.monthly_budget_usd' => 10, 'blogos.ai.proofreading.enabled' => true]);
        Http::preventStrayRequests();

        $this->blog = Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true, 'quality_profile' => 'si-note']);
        $this->post = Post::create([
            'blog_id' => $this->blog->id, 'wordpress_id' => 100, 'title_raw' => 'DOM入門', 'status' => 'publish',
            'content_raw' => '<p>本文</p>', 'link' => 'https://blog.example.test/js/100.html', 'normalized_path' => '/js/100.html',
            'wordpress_modified_gmt' => '2026-09-01 00:00:00',
        ]);
        $standard = app(QualityStandardLoader::class)->load('si-note');
        ArticleEvaluation::create([
            'blog_id' => $this->blog->id, 'post_id' => $this->post->id, 'evaluator_type' => 'ai', 'score' => 60,
            'evaluated_wordpress_modified_gmt' => $this->post->wordpress_modified_gmt, 'inbound_link_count' => 0,
            'quality_common_version' => $standard->commonVersion, 'quality_profile' => 'si-note', 'quality_profile_version' => $standard->profileVersion,
        ]);
        $this->actingAs(User::factory()->create());
    }

    protected function respond(string $text): \GuzzleHttp\Promise\PromiseInterface
    {
        return Http::response([
            'id' => 'resp_1', 'status' => 'completed', 'model' => 'gpt-6-luna',
            'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $text]]]],
            'usage' => ['input_tokens' => 2000, 'input_tokens_details' => ['cached_tokens' => 0], 'output_tokens' => 1000, 'output_tokens_details' => ['reasoning_tokens' => 100]],
        ]);
    }

    protected function article(string $content): string
    {
        return "=== タイトル ===\nDOM入門\n=== 本文 ===\n{$content}\n=== 指摘への対応 ===\n[]";
    }

    protected function proofreading(bool $ok): string
    {
        return "```json\n" . json_encode($ok
            ? ['result' => 'OK', 'findings' => [['location' => '導入', 'problem' => '言い回し', 'fix' => '…', 'severity' => '低']], 'summary' => '読みやすい']
            : ['result' => 'NG', 'findings' => [['location' => '「DOMとは」の1段落目', 'problem' => '助詞の誤り（「読み書きするの仕組み」）', 'fix' => '「読み書きする仕組み」にする', 'severity' => '高']], 'summary' => '誤りがある'],
            JSON_UNESCAPED_UNICODE) . "\n```";
    }

    protected function diagnosis(): string
    {
        $standard = app(QualityStandardLoader::class)->load('si-note');
        $judgments = fn (array $keys) => array_map(fn () => ['judgment' => '○', 'comment' => 'OK'], array_flip($keys));

        return json_encode(['required' => $judgments(array_keys($standard->required)), 'items' => $judgments(array_keys($standard->items)), 'summary' => 'よい'], JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  list<string>  $revisions  記事改修の本文（回ごと）
     * @param  list<bool>  $proofreadings  検閲の結果（回ごと。最後の値を繰り返す）
     */
    protected function fake(array $revisions, array $proofreadings): void
    {
        $count = ['revision' => 0, 'proofreading' => 0];
        Http::fake(['api.openai.com/v1/responses' => function (Request $request) use ($revisions, $proofreadings, &$count) {
            if (str_contains($request['input'], '記事を校閲する編集者')) {
                return $this->respond($this->proofreading($proofreadings[min($count['proofreading']++, count($proofreadings) - 1)]));
            }
            if (str_contains($request['input'], '=== 本文 ===')) {
                return $this->respond($this->article($revisions[min($count['revision']++, count($revisions) - 1)]));
            }

            return $this->respond($this->diagnosis());
        }]);
    }

    protected function runRevisionBatch(): AiBatchItem
    {
        Queue::fake();
        app(AiBatchService::class)->start($this->blog, AiMode::Revision, AiBatchTrigger::Manual, AiBatchTarget::All,
            [['article' => $this->post, 'reason' => null]], 'gpt-6-luna', 'medium', ['revision_scope' => 'minor'], null);
        app(AiBatchService::class)->runItem(app(AiBatchRepository::class)->findItem(AiBatchItem::sole()->id));

        return AiBatchItem::sole();
    }

    /**
     * @return list<string>
     */
    protected function purposes(): array
    {
        return AiGeneration::orderBy('id')->get()->map(fn ($generation) => $generation->purpose->value)->all();
    }

    public function test_structure_checker(): void
    {
        $checker = app(ArticleStructureChecker::class);
        $this->assertSame([], $checker->check(self::GOOD));

        $problems = fn (string $content) => array_column($checker->check($content), 'problem');

        // 必ず置く枠がない
        $this->assertContains('「情報の時点」（info-as-of）の枠がありません', $problems(str_replace('<p class="info-as-of">この記事は、2026年12月時点の公式ドキュメントに基づいています。</p>', '', self::GOOD)));
        // 並びの誤り（まとめが FAQ より前）・情報の時点が「この記事で分かること」の直後にない
        $swapped = str_replace('<div class="faq-box"><h2>よくある質問（FAQ）</h2></div><div class="summary-box"><h2>まとめ</h2><ul><li>DOMの基本</li></ul></div>',
            '<div class="summary-box"><h2>まとめ</h2><ul><li>DOMの基本</li></ul></div><div class="faq-box"><h2>よくある質問（FAQ）</h2></div>', self::GOOD);
        $this->assertContains('「まとめ」が「FAQ」より前にあります（記事の全体の並び：html-rules.md 2章）', $problems($swapped));
        $this->assertContains('「この記事で分かること」の直後にありません（html-rules.md 3-16）', $problems(str_replace('<p class="info-as-of">', '<p>導入の前</p><p class="info-as-of">', self::GOOD)));
        // 補足が見出しの直後・同じ用語の補足が2つ（リストの項目の中で、文の直後に置いた補足は正しい）
        $supplement = '<div class="supplement-box"><strong>補足：DOMとは？</strong><br>…</div>';
        $this->assertContains('用語の補足が、見出し「DOMとは」の直後にあります（html-rules.md 3-4）', $problems(str_replace('<h2>DOMとは</h2>', '<h2>DOMとは</h2>' . $supplement, self::GOOD)));
        $this->assertContains('同じ用語「DOM」の補足が2つあります（html-rules.md 3-4：同じ用語の補足は1回だけ）', $problems(self::GOOD . "<p>DOM</p>{$supplement}"));
        $this->assertSame([], $checker->check(str_replace('<p>導入です。</p>', '<ul><li>API を使う<div class="supplement-box"><strong>補足：APIとは？</strong><br>…</div></li></ul>', self::GOOD)));
        // h1・書きかけの印（コードの中は除く）
        $this->assertContains('本文に h1 があります（記事のタイトルはテーマが出す。html-rules.md 1-1）', $problems('<h1>題</h1>' . self::GOOD));
        $this->assertContains('書きかけの印が残っています', $problems(self::GOOD . '<p>TODO：あとで書く</p>'));
        $this->assertSame([], $checker->check(self::GOOD . '<pre><code>// TODO</code></pre>'));
    }

    public function test_parser_decides_by_severity(): void
    {
        $parser = app(AiOutputParser::class);

        $this->assertFalse($parser->proofreading($this->proofreading(false))['passed']);
        // 「低」だけなら OK（AI が NG と書いても、指摘の重さで決める）
        $this->assertTrue($parser->proofreading("```json\n{\"result\": \"NG\", \"findings\": [{\"problem\": \"言い回し\", \"fix\": \"…\", \"severity\": \"低\"}]}\n```")['passed']);
        $this->assertTrue($parser->proofreading("```json\n{\"result\": \"OK\", \"findings\": []}\n```")['passed']);
        $this->expectException(\App\Services\Ai\AiException::class);
        $parser->proofreading('指摘はありません');
    }

    public function test_batch_revision_is_proofread_and_revised_with_the_findings_before_scoring(): void
    {
        // 改修 → BlogOS の確認 OK → AI の検閲 NG → 指摘を渡して改修 → AI の検閲 OK → 採点
        $this->fake([self::GOOD, self::GOOD], [false, true]);

        $item = $this->runRevisionBatch();

        $this->assertSame(['revision', 'proofreading', 'revision', 'proofreading', 'quality_diagnosis'], $this->purposes());
        // 2回目の改修には、検閲の指摘を「直すべき指摘」として渡す（評価の指摘は渡さず、改修の指摘の記録にも残さない）
        $retry = AiGeneration::where('purpose', 'revision')->orderBy('id')->get()[1];
        $this->assertStringContainsString('（AI の検閲（AI 実行 #', $retry->input);
        $this->assertStringContainsString('- 指摘1：助詞の誤り（「読み書きするの仕組み」）（重さ：高）', $retry->input);
        $this->assertStringContainsString('  - どう直すか：「読み書きする仕組み」にする', $retry->input);
        $this->assertStringNotContainsString('- 検閲の指摘：', $retry->input);
        $this->assertSame(0, RevisionFinding::where('ai_generation_id', $retry->id)->count());
        // 同じ編集案を直す
        $this->assertSame(1, ArticleDraft::count());
        $this->assertSame(ArticleDraft::sole()->id, $retry->article_draft_id);

        $this->assertStringContainsString('AI の検閲（AI 実行 #', $item->message);
        $this->assertStringContainsString('の指摘1件を直しました', $item->message);
        $this->assertStringContainsString('検閲の指摘を1回直し、指摘がなくなりました', $item->message);
        $this->assertNotNull($item->diagnosis_generation_id);
    }

    public function test_structure_findings_go_back_without_ai(): void
    {
        // 改修の本文に「この記事で分かること」などがない → AI を使わずに戻す → 直った本文を AI で検閲
        $this->fake(['<h2>DOMとは</h2><p>本文</p>', self::GOOD], [true]);

        $item = $this->runRevisionBatch();

        $this->assertSame(['revision', 'revision', 'proofreading', 'quality_diagnosis'], $this->purposes());
        $retry = AiGeneration::where('purpose', 'revision')->orderBy('id')->get()[1];
        $this->assertStringContainsString('（BlogOS の確認の指摘。', $retry->input);
        $this->assertStringContainsString('「この記事で分かること」（point-box）の枠がありません', $retry->input);
        $this->assertStringContainsString('BlogOS の確認の指摘', $item->message);
    }

    public function test_returns_stop_at_the_limit(): void
    {
        // 検閲がずっと NG：戻すのは2回まで（3回目の検閲の後は、人に任せる）
        $this->fake([self::GOOD], [false]);

        $item = $this->runRevisionBatch();

        $this->assertSame(['revision', 'proofreading', 'revision', 'proofreading', 'revision', 'proofreading', 'quality_diagnosis'], $this->purposes());
        $this->assertStringContainsString('の指摘が、2回直しても1件残りました。人が確認してください。', $item->message);
    }

    public function test_without_proofreading_the_draft_is_scored_right_after_revision(): void
    {
        // 検閲を止めると、改修の後すぐに採点する
        config(['blogos.ai.proofreading.enabled' => false]);
        $this->fake(['<p>本文</p>'], [false]);

        $this->runRevisionBatch();

        $this->assertSame(['revision', 'quality_diagnosis'], $this->purposes());
    }

    public function test_new_article_via_api_is_proofread(): void
    {
        $this->fake([self::GOOD], [true]);

        $generation = app(AiRunService::class)->start(AiMode::NewArticle, $this->blog, null, null, ['メインキーワード' => 'DOM'], null, null, AiExecutionMethod::Api, 'gpt-6-luna', 'medium');

        $this->assertSame(AiGenerationStatus::Succeeded, $generation->status);
        $this->assertSame(['new_article', 'proofreading'], $this->purposes());
        $this->assertSame(ArticleDraft::sole()->id, AiGeneration::where('purpose', 'proofreading')->sole()->article_draft_id);
    }

    public function test_manual_proofreading_from_the_draft_screen_and_revision_with_the_findings(): void
    {
        $this->fake([self::GOOD], [false]);
        $this->runRevisionBatch();
        $draft = ArticleDraft::sole();
        AiGeneration::query()->delete();

        // 編集案の画面から検閲する
        $this->get(route('drafts.edit', ['id' => $draft->id]))->assertOk()
            ->assertSee(route('ai.generations.create', ['mode' => 'proofreading', 'target' => "drafts:{$draft->id}"]));
        $this->get(route('ai.generations.create', ['mode' => 'proofreading', 'target' => "drafts:{$draft->id}"]))->assertOk()->assertSee('書き方の決まり（部品の中身と位置）と文章の誤り');
        $this->post(route('ai.generations.store'), ['selected_blog_id' => $this->blog->id, 'mode' => 'proofreading', 'target' => "drafts:{$draft->id}", 'execution_method' => 'api'])->assertRedirect();

        // API 実行の Job（このテストでは Queue を止めているため、その場で動かす）
        $proofreading = AiGeneration::where('purpose', 'proofreading')->sole();
        app(AiRunService::class)->runApi($proofreading);
        $proofreading = $proofreading->fresh();
        $this->assertSame(AiGenerationStatus::Succeeded, $proofreading->status);
        $this->get(route('ai.generations.show', ['id' => $proofreading->id]))->assertOk()
            ->assertSee('検閲の結果：')->assertSee('NG')
            ->assertSee('助詞の誤り（「読み書きするの仕組み」）')
            ->assertSee('検閲の指摘で記事改修する');

        // 指摘を渡して改修する
        $this->post(route('ai.generations.revise-proofreading', ['id' => $proofreading->id]), ['selected_blog_id' => $this->blog->id])->assertRedirect();
        $revision = AiGeneration::where('purpose', 'revision')->sole();
        $this->assertSame($draft->id, $revision->article_draft_id);
        $this->assertStringContainsString("（AI の検閲（AI 実行 #{$proofreading->id}）の指摘。", $revision->input);
    }
}
