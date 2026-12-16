<?php

namespace App\Support\ListSettings\Definitions;

use Illuminate\Support\HtmlString;

/**
 * 投稿詳細・固定ページ詳細の「品質評価」パネルの一覧（D-193-01。以前は決まった列の表と、表示件数の行）。
 *
 * 行：開いている記事の品質評価（記事・その編集案の評価）。並べ替えていないときは、新しい順（ID の降順。見出しに ↓）。ID から、評価の画面を開く。
 * 最初の設定（⑦）：ID・日時・主体・対象（計算した項目：記事／編集案 #ID）・点数・必須条件・確定（以前の表と同じ）
 */
final class ArticleEvaluationList extends ArticleDetailList
{
    public function key(): string
    {
        return 'article-evaluations';
    }

    /**
     * 表示項目のポップアップの題名は「画面名＋パネル名＋表示項目」（記事詳細品質評価表示項目）
     */
    public function title(): string
    {
        return '記事詳細品質評価';
    }

    public function table(): string
    {
        return 'article_evaluations';
    }

    public function prefix(): string
    {
        return 'ev_';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.created_at', 'label' => '日時'],
            ['key' => 'base.evaluator_type', 'label' => '主体'],
            ['key' => 'computed.target', 'label' => '対象'],
            ['key' => 'base.score', 'label' => '点数'],
            ['key' => 'base.required_conditions_passed', 'label' => '必須条件'],
            ['key' => 'base.is_confirmed', 'label' => '確定'],
        ];
    }

    public function defaultSort(): ?array
    {
        return ['base.id', 'desc'];
    }

    public function computed(): array
    {
        return [
            // 対象：記事か、編集案 #ID（編集案の画面へのリンク）
            'target' => [
                'name'   => '対象（記事・編集案）',
                'type'   => 'text',
                'sql'    => fn (string $alias) => "case when {$alias}.article_draft_id is null then '記事' else concat('編集案 #', {$alias}.article_draft_id) end",
                'format' => fn ($value) => is_string($value) && str_starts_with($value, '編集案 #')
                    ? new HtmlString('<a href="' . e(route('drafts.edit', ['id' => (int) substr($value, strlen('編集案 #'))])) . '">' . e($value) . '</a>')
                    : $value,
            ],
        ];
    }

    public function formats(): array
    {
        return [
            // 必須条件：○・×・未確定（以前の表と同じ）
            'base.required_conditions_passed' => fn ($value) => match (true) {
                $value === null || $value === '' => '未確定',
                (bool) (int) $value              => '○',
                default                          => '×',
            },
            'base.is_confirmed' => fn ($value) => (bool) (int) $value ? '確定' : '',
        ];
    }

    public function recordUrl(string $table, mixed $id): ?string
    {
        return $table === 'article_evaluations' ? route('evaluations.show', ['id' => $id]) : parent::recordUrl($table, $id);
    }
}
