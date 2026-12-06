<?php

namespace App\Support\ListSettings\Definitions;

use App\Enums\SuggestionStatus;
use App\Models\TopicSuggestion;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;

/**
 * 記事の企画（/topics）の記事の案の一覧（D-156-01）。
 *
 * 行：選択中のブログの記事の案（記事の企画の案のうち type=article）。最初は、状態が確認待ちのものだけ（状態の条件として持つ。D-153-16）。
 * （以前の、子カテゴリの案に付いていた最初の記事の案は見送りにし、案を結ぶ列 parent_suggestion_id をなくした。D-157-01）
 * 並べ替えていないときは、確認待ちの表と同じく、カテゴリ → 優先度（高・中・低）→ 作った順（見出しに ↑・↓ は出さない）。
 * 「採用」「見送り」・「この案で新規記事を作る」は、今の「確認待ちの記事の案」「採用した記事の案」のパネルにも残す。ID から記事案詳細（/topics/{id}）を開く（D-158-01）。
 * 最初の設定（⑦）：ID・カテゴリ（検索可。選択のポップアップ）・記事の案（検索可）・キーワード・記事種類・優先度（検索可）・状態（検索可）・作成日時
 */
final class TopicSuggestionList extends ListDefinition
{
    public function key(): string
    {
        return 'topic-suggestions';
    }

    public function title(): string
    {
        return '記事案一覧';
    }

    public function table(): string
    {
        return 'topic_suggestions';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'category_id.name', 'label' => 'カテゴリ', 'search' => true],
            ['key' => 'base.title', 'label' => '記事の案', 'search' => true],
            ['key' => 'base.main_keyword', 'label' => 'キーワード'],
            ['key' => 'base.article_type', 'label' => '記事種類'],
            ['key' => 'base.priority', 'label' => '優先度', 'search' => true],
            ['key' => 'base.status', 'label' => '状態', 'search' => true],
            ['key' => 'base.created_at', 'label' => '作成日時'],
        ];
    }

    public function scope(Builder $query, string $alias): void
    {
        $this->scopeSelectedBlog($query, $alias);
        $query->where("{$alias}.type", 'article');
    }

    /**
     * 最初は、確認待ちだけ（確認待ちの表と同じ）
     */
    public function presetFilters(): array
    {
        return ['base.status' => [SuggestionStatus::Pending->value]];
    }

    /**
     * DB のアイコンから開く DB確認の一覧（記事の題材の提案）は、種類が記事の案だけ（D-156-03）
     */
    public function carriedFilters(): array
    {
        return ['base.type' => ['article']];
    }

    /**
     * カテゴリ → 優先度（高・中・低）→ 作った順（確認待ちの表と同じ）
     */
    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderBy("{$alias}.category_id")
            ->orderByRaw("field({$alias}.priority, 'high', 'medium', 'low') = 0")
            ->orderByRaw("field({$alias}.priority, 'high', 'medium', 'low')")
            ->orderBy("{$alias}.id");
    }

    public function choices(): array
    {
        return [
            'base.status'   => self::enumChoices(SuggestionStatus::class),
            'base.priority' => TopicSuggestion::PRIORITIES,
        ];
    }

    public function sourceLabels(): array
    {
        return [
            'category_id' => 'カテゴリ',
        ];
    }

    /**
     * 案は記事案詳細（D-158-01）、カテゴリはカテゴリ詳細を開く。ほかのテーブルは、DB確認の画面の詳細
     */
    public function recordUrl(string $table, mixed $id): ?string
    {
        return match ($table) {
            'topic_suggestions' => route('topics.show', ['id' => $id]),
            'categories'        => route('categories.show', ['id' => $id]),
            default             => parent::recordUrl($table, $id),
        };
    }

    public function emptyText(): string
    {
        return '条件に合う記事の案はありません。';
    }
}
