<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\BlogSettingHistory;
use App\Support\ListSettings\ListDefinition;
use Closure;
use Illuminate\Database\Query\Builder;

/**
 * ブログ情報の同期履歴（/blogs/histories）の、WordPressのサイト設定（blog_setting_histories）の一覧（D-153）。
 * 1つの画面のもう1つの一覧のため、URL の引数の頭に settings_ を付ける（ページは以前と同じ settings_page。②）。
 *
 * 行：全てのブログのサイト設定の変更（ブログによらない）。並べ替えていないときは、変更日時の新しい順。
 * 最初の設定（⑦）：ID・ブログ・キー・項目・変更前・変更後（計算した項目）・変更元・変更のまとまり・変更日時
 */
final class BlogSettingHistoryList extends ListDefinition
{
    public function key(): string
    {
        return 'blog-setting-histories';
    }

    public function title(): string
    {
        return 'WordPressのサイト設定の同期履歴一覧';
    }

    public function table(): string
    {
        return 'blog_setting_histories';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'blog_id.display_name', 'label' => 'ブログ'],
            ['key' => 'blog_setting_id.key', 'label' => 'キー'],
            ['key' => 'base.field', 'label' => '項目'],
            ['key' => 'computed.old_value', 'label' => '変更前'],
            ['key' => 'computed.new_value', 'label' => '変更後'],
            ['key' => 'base.source', 'label' => '変更元'],
            ['key' => 'base.change_set_id', 'label' => '変更のまとまり'],
            ['key' => 'base.changed_at', 'label' => '変更日時'],
        ];
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderByDesc("{$alias}.changed_at")->orderByDesc("{$alias}.id");
    }

    public function computed(): array
    {
        return BlogHistoryList::valueColumns(BlogSettingHistory::class, fn (string $class, Closure $value) => $this->perModel($class, $value));
    }

    public function prefix(): string
    {
        return 'settings_';
    }

    public function emptyText(): string
    {
        return '記録はありません。';
    }
}
