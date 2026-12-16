<?php

namespace App\Support\ListSettings\Definitions;

use App\Enums\AiExecutionMethod;
use App\Enums\AiGenerationStatus;
use App\Enums\AiMode;
use App\Models\AiGeneration;

/**
 * 投稿詳細・固定ページ詳細の「AI実行履歴」パネルの一覧（D-194-02。以前は「品質評価」パネルの中の「AI実行記録：」のリンクの列挙（新しい30件））。
 *
 * 行：開いている記事を対象にした AI の実行。並べ替えていないときは、新しい順（ID の降順。見出しに ↓）。ID から、AI実行の記録（/ai/{id}）を開く。
 * 項目・リンクは、AI実行履歴一覧（AiGenerationList）と同じ。この記事だけのため、最初の設定に「対象」の列は置かない。
 * 最初の設定（⑦）：ID・実行モード（改修の範囲も）・状態・実行方式・モデル・日時
 */
final class ArticleAiGenerationList extends ArticleDetailList
{
    public function key(): string
    {
        return 'article-ai-generations';
    }

    /**
     * 表示項目のポップアップの題名は「画面名＋パネル名＋表示項目」（記事詳細AI実行履歴表示項目）
     */
    public function title(): string
    {
        return '記事詳細AI実行履歴';
    }

    /**
     * 1つの画面に一覧がいくつもあるため、URL の引数の頭を分ける
     */
    public function prefix(): string
    {
        return 'ai_';
    }

    public function table(): string
    {
        return 'ai_generations';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'computed.mode', 'label' => '実行モード'],
            ['key' => 'base.status', 'label' => '状態'],
            ['key' => 'base.execution_method', 'label' => '実行方式'],
            ['key' => 'base.model', 'label' => 'モデル'],
            ['key' => 'base.created_at', 'label' => '日時'],
        ];
    }

    public function defaultSort(): ?array
    {
        return ['base.id', 'desc'];
    }

    public function choices(): array
    {
        return [
            'base.purpose'          => self::enumChoices(AiMode::class),
            'base.status'           => self::enumChoices(AiGenerationStatus::class),
            'base.execution_method' => self::enumChoices(AiExecutionMethod::class),
        ];
    }

    public function computed(): array
    {
        return [
            // 実行モード（記事改修は、改修の範囲も）
            'mode' => [
                'name' => '実行モード（改修の範囲）',
                'type' => 'text',
                'load' => $this->perModel(AiGeneration::class, fn (AiGeneration $generation) => $generation->purpose->label() . ($generation->revision_scope ? '（' . $generation->revision_scope->label() . '）' : '')),
            ],
        ];
    }

    public function recordUrl(string $table, mixed $id): ?string
    {
        return $table === 'ai_generations' ? route('ai.generations.show', ['id' => $id]) : parent::recordUrl($table, $id);
    }
}
