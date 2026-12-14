<?php

namespace App\Support\ListSettings\Definitions;

use App\Support\ScheduledTasks;
use Illuminate\Database\Query\Builder;

/**
 * 定期実行の詳細（/scheduled-tasks/{key}）の「履歴」パネルの一覧（D-189-05）。
 *
 * 行：開いている定期実行の、定期実行・即時実行の記録（定期実行履歴一覧の、内容がこの定期実行の行）。並べ替えていないときは、開始の新しい順。
 * 一覧パネルと同じく、「検索条件」の表（定期実行：名前）・全○件・15行を超える分のスクロール・見出しでの並べ替え・ページ送り・DB と設定（歯車）のアイコンを出す。
 * DB のアイコンは、BlogOS の DB の定期実行の記録の一覧を、この定期実行の条件で開く。条件パネル・その下の履歴パネルは出さない（詳細の画面の中のパネルのため）。
 * 項目・リンク・出し方は、定期実行履歴一覧（ScheduledTaskRunList）と同じ。この定期実行だけのため、最初の設定に「内容」の列は置かない。
 * 設定は、定期実行履歴一覧と分ける（キー scheduled-task-detail-runs。全ての定期実行で同じ設定）。
 */
final class ScheduledTaskDetailRunList extends ScheduledTaskRunList
{
    /** 開いている定期実行のキー（例：blogs:sync。表示項目のポップアップの「更新」では使わない） */
    protected ?string $taskKey = null;

    public function forTask(string $key): static
    {
        $this->taskKey = $key;

        return $this;
    }

    public function key(): string
    {
        return 'scheduled-task-detail-runs';
    }

    /**
     * 表示項目のポップアップの題名は「画面名＋パネル名＋表示項目」（定期実行詳細履歴表示項目）
     */
    public function title(): string
    {
        return '定期実行詳細履歴';
    }

    public function defaults(): array
    {
        return array_values(array_filter(parent::defaults(), fn (array $item) => $item['key'] !== 'base.task_key'));
    }

    /**
     * 条件パネルは出さない（行は、いつもこの定期実行の記録）
     */
    public function filterable(): bool
    {
        return false;
    }

    public function history(): ?array
    {
        return null;
    }

    public function scope(Builder $query, string $alias): void
    {
        parent::scope($query, $alias);
        $query->where("{$alias}.task_key", $this->taskKey ?? '');
    }

    /**
     * 「検索条件」の表：定期実行：名前（メニューと同じ名前）
     */
    public function fixedConditions(): array
    {
        return $this->taskKey !== null ? ['定期実行' => ScheduledTasks::get($this->taskKey) !== null ? ScheduledTasks::menuLabel($this->taskKey) : $this->taskKey] : [];
    }

    /**
     * DB のアイコン：この定期実行の記録（開く先の、定期実行のキーの条件にする）
     */
    public function carriedFilters(): array
    {
        return $this->taskKey !== null ? ['base.task_key' => $this->taskKey] : [];
    }
}
