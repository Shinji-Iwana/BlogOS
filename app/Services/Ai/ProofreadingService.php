<?php

namespace App\Services\Ai;

use App\Enums\AiExecutionMethod;
use App\Enums\AiGenerationStatus;
use App\Enums\AiMode;
use App\Enums\RevisionScope;
use App\Models\AiGeneration;
use App\Models\ArticleDraft;
use App\Models\Blog;
use App\Models\Page;
use App\Models\Post;
use App\Services\Quality\ArticleStructureChecker;

/**
 * 検閲（D-164-04）：執筆（記事改修・新規記事作成）の後に、書き方の決まりと文章の誤りを確かめ、指摘があれば執筆に戻す。
 *
 * 1. BlogOS の確認（ArticleStructureChecker。料金なし）：部品の並び・必ず置く枠・補足の位置・書きかけの印。指摘があれば AI を使わずに戻す
 * 2. AI の検閲（実行モード proofreading）：誤字・脱字・不自然な文・表記の揺れ・部品の中身と位置。重さ「高」「中」の指摘があれば戻す
 * 3. 戻すときは、指摘を「直すべき指摘」として渡して記事改修をやり直す（評価の指摘ではないため、改修の指摘の記録 RevisionFinding には残さない）
 *
 * 戻すのは、1回の執筆につき max_returns 回まで（料金と時間が際限なく増えないように）。内容の質は、この後の品質診断（採点）で見る
 */
class ProofreadingService
{
    /**
     * 記事改修の「直すべき指摘」を、検閲の指摘に差し替える値（PromptBuilder。人が提供した情報には出さない）
     */
    public const PARAMETER = '検閲の指摘';

    public function __construct(
        protected AiRunService $runService,
        protected AiApiPolicy $apiPolicy,
        protected AiOutputParser $parser,
        protected ArticleStructureChecker $checker,
    ) {
    }

    public function enabled(): bool
    {
        return (bool) config('blogos.ai.proofreading.enabled');
    }

    /**
     * BlogOS の確認の指摘（投稿だけ。HTML のルールのないブログでは確かめない）
     *
     * @return list<array{location: string, problem: string, fix: string, severity: string}>
     */
    public function structureFindings(Blog $blog, ArticleDraft $draft): array
    {
        $isPage = $draft->page_id !== null || $draft->target_type?->value === 'page';
        if ($isPage || ! is_array(config('blogos.article_html.' . $blog->quality_profile))) {
            return [];
        }

        return $this->checker->check((string) $draft->content_raw);
    }

    /**
     * AI の検閲の結果（失敗した・まだ終わっていない実行は null）
     *
     * @return array{passed: bool, findings: list<array{location: string|null, problem: string|null, fix: string|null, severity: string}>, summary: string|null}|null
     */
    public function result(AiGeneration $generation): ?array
    {
        if ($generation->purpose !== AiMode::Proofreading || $generation->status !== AiGenerationStatus::Succeeded || blank($generation->output)) {
            return null;
        }

        try {
            return $this->parser->proofreading((string) $generation->output);
        } catch (AiException) {
            return null;
        }
    }

    /**
     * 執筆の後の検閲と、指摘があれば執筆に戻すことを、上限まで繰り返す（API実行。記事の処理の Job の中で呼ぶ）。
     * 記事改修は、渡したモデル・推論の深さで行う。検閲は、検閲の標準のモデル・推論の深さで行う
     *
     * @return array{passed: bool|null, returns: int, notes: list<string>}  passed：指摘がなくなった（true）・上限まで直しても残った（false）・止まった（null）
     *
     * @throws AiApiUnavailableException APIキーがない・費用の上限（呼び出し側で、まとめて実行を止める）
     */
    public function refine(Blog $blog, Post|Page|null $article, ArticleDraft $draft, string $model, string $effort, ?int $userId): array
    {
        $maxReturns = max(0, (int) config('blogos.ai.proofreading.max_returns'));
        $defaults = $this->apiPolicy->defaults(AiMode::Proofreading);
        $notes = [];

        for ($returns = 0; ; $returns++) {
            $draft = $draft->fresh() ?? $draft;

            // 1. BlogOS の確認
            $findings = $this->structureFindings($blog, $draft);
            $source = 'BlogOS の確認';

            // 2. AI の検閲
            if ($findings === []) {
                try {
                    $generation = $this->runService->start(AiMode::Proofreading, $blog, $article, $draft, [], null, $userId,
                        AiExecutionMethod::Api, $defaults['model'], $defaults['effort'], runApiNow: true);
                } catch (AiApiUnavailableException $e) {
                    throw $e;
                } catch (AiException $e) {
                    $notes[] = "検閲できませんでした：{$e->getMessage()}";

                    return ['passed' => null, 'returns' => $returns, 'notes' => $notes];
                }
                $result = $this->result($generation);
                if ($result === null) {
                    $notes[] = "検閲に失敗しました（AI 実行 #{$generation->id}）：" . ($generation->error ?? '結果を読み取れませんでした');

                    return ['passed' => null, 'returns' => $returns, 'notes' => $notes];
                }
                if ($result['passed']) {
                    $notes[] = $returns === 0 ? "検閲で指摘はありませんでした（AI 実行 #{$generation->id}）。" : "検閲の指摘を{$returns}回直し、指摘がなくなりました（AI 実行 #{$generation->id}）。";

                    return ['passed' => true, 'returns' => $returns, 'notes' => $notes];
                }
                $findings = array_values(array_filter($result['findings'], fn ($finding) => $finding['severity'] !== '低'));
                $source = "AI の検閲（AI 実行 #{$generation->id}）";
            }

            if ($returns >= $maxReturns) {
                $notes[] = "{$source}の指摘が、{$maxReturns}回直しても" . count($findings) . '件残りました。人が確認してください。';

                return ['passed' => false, 'returns' => $returns, 'notes' => $notes];
            }

            // 3. 執筆に戻す（指摘を渡して記事改修）
            try {
                $revision = $this->runService->start(AiMode::Revision, $blog, $article, $draft,
                    [self::PARAMETER => ArticleStructureChecker::describe($findings, $source)], RevisionScope::Minor, $userId,
                    AiExecutionMethod::Api, $model, $effort, runApiNow: true);
            } catch (AiApiUnavailableException $e) {
                throw $e;
            } catch (AiException $e) {
                $notes[] = "{$source}の指摘で改修できませんでした：{$e->getMessage()}";

                return ['passed' => null, 'returns' => $returns, 'notes' => $notes];
            }
            if ($revision->status !== AiGenerationStatus::Succeeded) {
                $notes[] = "{$source}の指摘での改修に失敗しました（AI 実行 #{$revision->id}）：" . ($revision->error ?? '不明');

                return ['passed' => null, 'returns' => $returns, 'notes' => $notes];
            }
            $notes[] = "{$source}の指摘" . count($findings) . "件を直しました（AI 実行 #{$revision->id}）。";
        }
    }
}
