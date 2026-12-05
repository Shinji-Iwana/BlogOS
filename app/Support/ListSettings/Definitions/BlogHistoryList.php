<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\BlogHistory;
use App\Support\DisplayTime;
use App\Support\ListSettings\ListDefinition;
use App\Support\UrlLink;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;

/**
 * ブログ情報の同期履歴（/blogs/histories）の、BlogOS側の情報（blog_histories）の一覧（D-153）。
 * 1つの画面に2つの一覧があるため、一覧ごとに設定し、条件パネルも分ける（②）。この一覧の URL の引数は頭に何も付けない（もう1つは settings_）。
 *
 * 行：全てのブログの変更（ブログによらない）。並べ替えていないときは、変更日時の新しい順。
 * 最初の設定（⑦）：ID・ブログ・項目・変更前・変更後（計算した項目）・変更元・利用者・変更のまとまり・変更日時
 */
final class BlogHistoryList extends ListDefinition
{
    public function key(): string
    {
        return 'blog-histories';
    }

    public function title(): string
    {
        return 'BlogOS側の情報の同期履歴一覧';
    }

    public function table(): string
    {
        return 'blog_histories';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'blog_id.display_name', 'label' => 'ブログ'],
            ['key' => 'base.field', 'label' => '項目'],
            ['key' => 'computed.old_value', 'label' => '変更前'],
            ['key' => 'computed.new_value', 'label' => '変更後'],
            ['key' => 'base.source', 'label' => '変更元'],
            ['key' => 'user_id.name', 'label' => '利用者'],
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
        return self::valueColumns(BlogHistory::class, fn (string $class, Closure $value) => $this->perModel($class, $value));
    }

    /**
     * 変更前・変更後（計算した項目。ブログのサイト設定の履歴と共通）：変わった項目が日時なら日本時間にし、URL ならリンクにする（以前の画面と同じ）
     *
     * @param  class-string<Model>  $class
     * @param  Closure(string, Closure): Closure  $perModel
     * @return array<string, array<string, mixed>>
     */
    public static function valueColumns(string $class, Closure $perModel): array
    {
        $shown = fn (string $column) => fn (Model $history) => $history->{$column} !== null && $history->{$column} !== ''
            ? UrlLink::html(DisplayTime::value((string) $history->field, $history->{$column}))
            : null;

        return [
            'old_value' => ['name' => '変更前（日時は日本時間）', 'type' => 'long', 'load' => $perModel($class, $shown('old_value'))],
            'new_value' => ['name' => '変更後（日時は日本時間）', 'type' => 'long', 'load' => $perModel($class, $shown('new_value'))],
        ];
    }

    public function emptyText(): string
    {
        return '記録はありません。';
    }
}
