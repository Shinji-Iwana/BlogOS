<?php

namespace App\Support\ListSettings\Definitions;

use App\Enums\DraftOrigin;
use App\Enums\DraftState;
use App\Enums\PushResourceType;
use App\Enums\RevisionScope;
use App\Models\ArticleDraft;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;

/**
 * 編集案一覧（/drafts）の一覧（D-153）。
 *
 * 行：選択中のブログの編集案。最初は作業中（編集中・確認待ち）だけで、画面の上のリンク（URL の all=1）で、反映済み・破棄したものも出す。
 * どちらかは「検索条件」の表に、いつもの条件として出す。並べ替えていないときは、更新の新しい順（見出しに ↓）。ID から、編集案の画面を開く。
 * 最初の設定（⑦）：ID・タイトル・対象（計算した項目：新規の・既存の＋記事の種類）・状態（検索可）・改修範囲・作成元（計算した項目：作成元と作った人）・更新
 */
final class DraftList extends ListDefinition
{
    public function key(): string
    {
        return 'drafts';
    }

    public function title(): string
    {
        return '編集案一覧';
    }

    public function table(): string
    {
        return 'article_drafts';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.title_raw', 'label' => 'タイトル', 'search' => true],
            ['key' => 'computed.target', 'label' => '対象'],
            ['key' => 'base.state', 'label' => '状態', 'search' => true],
            ['key' => 'base.revision_scope', 'label' => '改修範囲'],
            ['key' => 'computed.origin', 'label' => '作成元'],
            ['key' => 'base.updated_at', 'label' => '更新'],
        ];
    }

    /**
     * 反映済み・破棄したものも出すか（URL の all=1）
     */
    protected function includeClosed(): bool
    {
        return $this->request()->boolean('all');
    }

    public function scope(Builder $query, string $alias): void
    {
        $this->scopeSelectedBlog($query, $alias);
        if (! $this->includeClosed()) {
            $query->whereIn("{$alias}.state", array_map(fn (DraftState $state) => $state->value, DraftState::active()));
        }
    }

    public function defaultSort(): ?array
    {
        return ['base.updated_at', 'desc'];
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderByDesc("{$alias}.updated_at")->orderByDesc("{$alias}.id");
    }

    public function choices(): array
    {
        return [
            'base.state'          => self::enumChoices(DraftState::class),
            'base.revision_scope' => self::enumChoices(RevisionScope::class),
            'base.origin'         => self::enumChoices(DraftOrigin::class),
            'base.target_type'    => self::enumChoices(PushResourceType::class),
        ];
    }

    public function computed(): array
    {
        return [
            // 対象：新規の・既存の＋記事の種類（例：既存の投稿）
            'target' => [
                'name' => '対象（新規・既存と記事の種類）',
                'type' => 'text',
                'load' => $this->perModel(ArticleDraft::class, fn (ArticleDraft $draft) => ($draft->isNewArticle() ? '新規の' : '既存の') . $draft->target_type->label()),
            ],
            // 作成元：作成元（人・AI など）と、作った人
            'origin' => [
                'name' => '作成元（作った人）',
                'type' => 'text',
                'load' => $this->perModel(ArticleDraft::class, fn (ArticleDraft $draft) => $draft->origin->label() . '（' . ($draft->creator?->name ?? '-') . '）', ['creator:id,name']),
            ],
        ];
    }

    public function recordUrl(string $table, mixed $id): ?string
    {
        return $table === 'article_drafts' ? route('drafts.edit', ['id' => $id]) : parent::recordUrl($table, $id);
    }

    /**
     * いつもの条件：作業中だけか、反映済み・破棄したものも出すか
     */
    public function fixedConditions(): array
    {
        return ['表示する編集案' => $this->includeClosed() ? '全て（反映済み・破棄したものも含む）' : '作業中のもの（編集中・確認待ち）だけ'];
    }

    public function keepParams(): array
    {
        return ['all'];
    }

    public function emptyText(): string
    {
        return 'ありません。';
    }
}
