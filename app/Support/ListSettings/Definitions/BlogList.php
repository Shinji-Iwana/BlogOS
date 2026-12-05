<?php

namespace App\Support\ListSettings\Definitions;

use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;

/**
 * ブログ一覧（/blogs）の一覧（D-153）。
 *
 * 行：登録した全てのブログ。並べ替えていないときは、登録の順。ID から、ブログの詳細（/blogs/{id}）を開く。
 * 最初の設定（⑦）：ID・表示名・ホームURL・品質基準（なければ「（未設定）」）・選択中（○）・アーカイブ・登録日時
 */
final class BlogList extends ListDefinition
{
    public function key(): string
    {
        return 'blogs';
    }

    public function title(): string
    {
        return 'ブログ一覧';
    }

    public function table(): string
    {
        return 'blogs';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.display_name', 'label' => '表示名'],
            ['key' => 'base.home', 'label' => 'ホームURL'],
            ['key' => 'base.quality_profile', 'label' => '品質基準'],
            ['key' => 'base.is_selected', 'label' => '選択中'],
            ['key' => 'base.archived_at', 'label' => 'アーカイブ'],
            ['key' => 'base.created_at', 'label' => '登録日時'],
        ];
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderBy("{$alias}.id");
    }

    public function formats(): array
    {
        return [
            'base.quality_profile' => fn ($value) => $value ?? '（未設定）',
            'base.is_selected'     => fn ($value) => (int) $value === 1 ? '○' : '',
        ];
    }

    public function recordUrl(string $table, mixed $id): ?string
    {
        return $table === 'blogs' ? route('blogs.show', $id) : parent::recordUrl($table, $id);
    }

    public function emptyText(): string
    {
        return '登録されているブログがありません。';
    }
}
