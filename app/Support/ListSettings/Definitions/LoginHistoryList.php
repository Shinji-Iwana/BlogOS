<?php

namespace App\Support\ListSettings\Definitions;

use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\HtmlString;

/**
 * ログイン履歴（/login/histories）の一覧（D-153）。
 *
 * 行：全てのログインの記録（ブログによらない）。並べ替えていないときは、新しい順。
 * 最初の設定（⑦）：ID・日時・結果・メールアドレス・利用者・IPアドレス・ブラウザ。ログインの失敗・停止中の試行は太字
 */
final class LoginHistoryList extends ListDefinition
{
    /** 結果の名前（以前の画面と同じ） */
    public const EVENTS = [
        'login_succeeded' => 'ログイン成功',
        'login_failed'    => 'ログイン失敗',
        'login_locked'    => 'ログイン停止中の試行',
        'logout'          => 'ログアウト',
    ];

    public function key(): string
    {
        return 'login-histories';
    }

    public function title(): string
    {
        return 'ログイン履歴一覧';
    }

    public function table(): string
    {
        return 'login_histories';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.occurred_at', 'label' => '日時'],
            ['key' => 'base.event', 'label' => '結果'],
            ['key' => 'base.email', 'label' => 'メールアドレス'],
            ['key' => 'user_id.name', 'label' => '利用者'],
            ['key' => 'base.ip_address', 'label' => 'IPアドレス'],
            ['key' => 'base.user_agent', 'label' => 'ブラウザ'],
        ];
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderByDesc("{$alias}.occurred_at")->orderByDesc("{$alias}.id");
    }

    public function choices(): array
    {
        return ['base.event' => self::EVENTS];
    }

    public function formats(): array
    {
        return [
            // 失敗・停止中の試行は太字（以前の画面と同じ）
            'base.event' => fn ($value) => in_array($value, ['login_failed', 'login_locked'], true)
                ? new HtmlString('<strong>' . e(self::EVENTS[$value]) . '</strong>')
                : null,
        ];
    }

    public function emptyText(): string
    {
        return '記録はありません。';
    }
}
