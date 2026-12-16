<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\ArticleMaterial;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\HtmlString;

/**
 * 投稿詳細・固定ページ詳細の「紹介している教材」パネルの一覧（D-193-01。以前は決まった列の表と、表示件数の行）。
 *
 * 行：開いている記事の教材の記録。並べ替えていないときは、記録した順（ID の昇順。見出しに ↑。以前の「本文の順」）。教材の名前から、教材の画面を開く。
 * 最初の設定（⑦）：ID・種類・教材・記録の元・見直し（計算した項目：見直しが要る理由。以前の表と同じ）
 */
final class ArticleMaterialList extends ArticleDetailList
{
    public function key(): string
    {
        return 'article-materials';
    }

    public function title(): string
    {
        return '記事詳細紹介している教材';
    }

    public function table(): string
    {
        return 'article_materials';
    }

    public function prefix(): string
    {
        return 'mat_';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'material_id.kind', 'label' => '種類'],
            ['key' => 'material_id.name', 'label' => '教材'],
            ['key' => 'base.source', 'label' => '記録の元'],
            ['key' => 'computed.review', 'label' => '見直し'],
        ];
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderBy("{$alias}.id");
    }

    public function defaultSort(): ?array
    {
        return ['base.id', 'asc'];
    }

    public function computed(): array
    {
        return [
            // 見直し：教材の情報や記事が、最後に見直した後に変わった場合の、見直しが要る理由（ArticleMaterial::reviewReason）
            'review' => [
                'name'   => '見直し（見直しが要る理由）',
                'type'   => 'text',
                'load'   => $this->perModel(ArticleMaterial::class, fn (ArticleMaterial $record) => $record->reviewReason(),
                    ['material.successors', 'post:id,wordpress_modified_gmt', 'page:id,wordpress_modified_gmt']),
                'filter' => null,
                'format' => fn ($value) => $value !== null && $value !== '' ? new HtmlString('<span class="text-warn">' . e($value) . '</span>') : null,
            ],
        ];
    }

    public function recordUrl(string $table, mixed $id): ?string
    {
        return $table === 'materials' ? route('materials.edit', ['id' => $id]) : parent::recordUrl($table, $id);
    }

    public function emptyText(): string
    {
        return '本文に、登録済みの教材のリンクはありません。';
    }
}
