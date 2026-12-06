<?php

namespace App\Support\ListSettings\Definitions;

use App\Enums\SuggestionStatus;
use App\Models\Blog;
use App\Models\TopicSuggestion;
use App\Services\Terms\CategoryTreeService;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;

/**
 * 子カテゴリ案一覧（/categories/suggestions）の一覧（D-154-03。以前は確認待ちの案だけの決まった列の表。D-149-02）。
 *
 * 行：選択中のブログの子カテゴリの案（記事の企画の案のうち type=category）。最初は、状態が確認待ちのものだけ（状態の条件として持つ。D-153-16）。
 * 並べ替えていないときは、以前と同じく、親カテゴリはカテゴリ一覧と同じ順 → 優先度（高・中・低）→ 作った順（見出しに ↑・↓ は出さない）。
 * ID から子カテゴリ案詳細（/categories/suggestions/{id}）を開く。「登録」「見送り」は詳細の画面に置く（一覧には出さない）。
 * 最初の設定（⑦）：ID・親カテゴリ（検索可。選択のポップアップ）・名前（検索可）・スラッグ・優先度（検索可）・状態（検索可）・作成日時
 */
final class CategorySuggestionList extends ListDefinition
{
    public function key(): string
    {
        return 'category-suggestions';
    }

    public function title(): string
    {
        return '子カテゴリ案一覧';
    }

    public function table(): string
    {
        return 'topic_suggestions';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'category_id.name', 'label' => '親カテゴリ', 'search' => true],
            ['key' => 'base.title', 'label' => '名前', 'search' => true],
            ['key' => 'base.slug', 'label' => 'スラッグ'],
            ['key' => 'base.priority', 'label' => '優先度', 'search' => true],
            ['key' => 'base.status', 'label' => '状態', 'search' => true],
            ['key' => 'base.created_at', 'label' => '作成日時'],
        ];
    }

    public function scope(Builder $query, string $alias): void
    {
        $this->scopeSelectedBlog($query, $alias);
        $query->where("{$alias}.type", 'category');
    }

    /**
     * 最初は、確認待ちだけ（以前の画面と同じ）
     */
    public function presetFilters(): array
    {
        return ['base.status' => [SuggestionStatus::Pending->value]];
    }

    /**
     * DB のアイコンから開く DB確認の一覧（記事の題材の提案）は、種類が子カテゴリの案だけ（D-156-03）
     */
    public function carriedFilters(): array
    {
        return ['base.type' => ['category']];
    }

    /**
     * 親カテゴリはカテゴリ一覧と同じ順 → 優先度（高・中・低）→ 作った順（以前の画面と同じ）
     */
    public function defaultOrder(Builder $query, string $alias): void
    {
        $blog = Blog::find($this->selectedBlogId());
        $ids = $blog !== null ? app(CategoryTreeService::class)->tree($blog)->pluck('id')->map(fn ($id) => (int) $id)->all() : [];
        if ($ids !== []) {
            // 親カテゴリのない案・一覧にないカテゴリの案は後ろ
            $query->orderByRaw("field({$alias}.category_id, " . implode(',', array_reverse($ids)) . ') desc');
        }
        $query->orderByRaw("field({$alias}.priority, 'high', 'medium', 'low') = 0")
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
            'category_id' => '親カテゴリ',
        ];
    }

    /**
     * 案は子カテゴリ案詳細、親カテゴリはカテゴリ詳細を開く。ほかのテーブルは、DB確認の画面の詳細
     */
    public function recordUrl(string $table, mixed $id): ?string
    {
        return match ($table) {
            'topic_suggestions' => route('categories.suggestions.show', ['id' => $id]),
            'categories'        => route('categories.show', ['id' => $id]),
            default             => parent::recordUrl($table, $id),
        };
    }

    public function emptyText(): string
    {
        return '条件に合う子カテゴリの案はありません。';
    }
}
