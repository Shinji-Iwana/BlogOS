<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\Notice;
use App\Support\DisplayTime;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\HtmlString;

/**
 * お知らせ履歴（/notices）の一覧（D-153）。
 *
 * 行：全てのお知らせ（ブログによらない）。並べ替えていないときは、お知らせ日の新しい順。行の色は、要対応は薄い赤、注意は薄い黄（D-74-08）。
 * 最初の設定（⑦）：ID・お知らせ日・メッセージ（計算した項目：確認する画面へのリンクも）・状態（計算した項目：確認済み・変動・解消）。
 * 確認済みにするチェックは、行ごとの操作の列（いつも右端。③）
 */
final class NoticeList extends ListDefinition
{
    public function key(): string
    {
        return 'notices';
    }

    public function title(): string
    {
        return 'お知らせ履歴一覧';
    }

    public function table(): string
    {
        return 'notices';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.occurred_at', 'label' => 'お知らせ日'],
            ['key' => 'computed.message', 'label' => 'メッセージ'],
            ['key' => 'computed.state', 'label' => '状態'],
        ];
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderByDesc("{$alias}.occurred_at")->orderByDesc("{$alias}.id");
    }

    public function computed(): array
    {
        return [
            // メッセージで1行、確認する画面へのリンクで1行
            'message' => [
                'name' => 'メッセージと確認する画面',
                'type' => 'long',
                'load' => $this->perModel(Notice::class, fn (Notice $notice) => new HtmlString(e($notice->message)
                    . ($notice->url ? '<br><a href="' . e($notice->url) . '">' . e($notice->link_label ?? '確認する') . '</a>' : ''))),
            ],
            // 状態：確認済み（日時と確認した人）・未確認（太字）。変動・解消は、その日時を添える
            'state' => [
                'name' => '確認・変動・解消',
                'type' => 'text',
                'load' => $this->perModel(Notice::class, function (Notice $notice) {
                    $html = $notice->isConfirmed()
                        ? '確認済み<br><span class="text-muted">' . e(DisplayTime::format($notice->confirmed_at) . ($notice->confirmer ? '（' . $notice->confirmer->name . '）' : '')) . '</span>'
                        : '<strong>未確認</strong>';
                    if ($notice->changed_at) {
                        $html .= '<br><span class="notice-tag">変動</span> <span class="text-muted">' . e(DisplayTime::format($notice->changed_at)) . '</span>';
                    }
                    if ($notice->resolved_at) {
                        $html .= '<br><span class="notice-tag">解消</span> <span class="text-muted">' . e(DisplayTime::format($notice->resolved_at)) . '</span>';
                    }

                    return new HtmlString($html);
                }, ['confirmer:id,name']),
            ],
        ];
    }

    public function rowClasses(array $ids): array
    {
        return $this->models(Notice::class, $ids)->map(fn (Notice $notice) => $notice->level === 'error' ? 'row-danger' : 'row-attention')->all();
    }

    public function emptyText(): string
    {
        return 'お知らせはありません。';
    }
}
