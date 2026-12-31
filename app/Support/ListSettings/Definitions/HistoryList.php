<?php

namespace App\Support\ListSettings\Definitions;

use App\Support\DatabaseTables;
use App\Support\DisplayTime;
use App\Support\ListSettings\ListDefinition;
use App\Support\ListSettings\ListTable;
use App\Support\UrlLink;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 一覧の履歴パネルの一覧（一覧の下に出す。D-153-12。docs/BLOGOS_UI.md 3-8・3-9）。
 *
 * 行：一覧（元の一覧）の検索条件に合う行の、変更履歴のテーブル（DatabaseTables::history）の行。元の一覧の条件をそのまま使う（この一覧の条件パネルはない）。
 * 「検索条件」の表は、元の一覧と同じものを出す。並べ替えていないときは、更新日時（changed_at）の新しい順。
 * 外せない項目は、ID（履歴の詳細を開くリンク）と更新日時（リンクにしない）。設定は元の一覧ごと（キーは「元の一覧のキー.histories」）。
 * 最初の設定（⑦）：ID・更新日時・元の行の名前（元の一覧の historyNameItems で変えられる）・項目・変更前・変更後（計算した項目）・変更元・利用者
 *
 * DB確認の画面（/database/ の中）でない画面の履歴パネルは、更新日時が直近7日（今日を含む7日。日本時間の日付）の行だけを出し、
 * 「検索条件」の表の最後に「更新日時：a〜b」を出す。DB のアイコンで開く DB確認の一覧にも、この更新日時の条件を引き継ぐ。
 * 全ての履歴は DB確認の画面で見る（D-162-01）
 */
final class HistoryList extends ListDefinition
{
    /** 設定のキーの後ろに付ける文字 */
    public const SUFFIX = '.histories';

    /** 更新日時の列（外せない項目） */
    public const CHANGED_AT = 'changed_at';

    /** DB確認の画面でない画面の履歴パネルに出す日数（今日を含む。D-162-01） */
    public const RECENT_DAYS = 7;

    /** 「検索条件」の表の、更新日時の見出し */
    public const CHANGED_AT_LABEL = '更新日時';

    /**
     * @param  ListDefinition  $parent  元の一覧の定義
     * @param  ListTable|null  $parentList  元の一覧（行の絞り方に使う。設定の保存のときは、なくてよい）
     */
    public function __construct(protected ListDefinition $parent, protected ?ListTable $parentList = null)
    {
    }

    /**
     * 元の一覧（なければ、この画面の URL の引数で作る）
     */
    public function parentList(): ListTable
    {
        return $this->parentList ??= new ListTable($this->parent, $this->request());
    }

    /**
     * 履歴のテーブルと、履歴の元を指す列
     *
     * @return array{0: string, 1: string}
     */
    protected function target(): array
    {
        return $this->parent->history();
    }

    public function key(): string
    {
        return $this->parent->key() . self::SUFFIX;
    }

    /**
     * 「画面の名前 + パネルの名前」（例：カテゴリ履歴。表示項目のポップアップの題名は、これに「表示項目」を付ける。D-153-14。パネルの名前は「履歴」。D-184-01）
     */
    public function title(): string
    {
        return preg_replace('/一覧$/u', '', $this->parent->title()) . '履歴';
    }

    public function table(): string
    {
        return $this->target()[0];
    }

    public function fixedColumns(): array
    {
        return [self::CHANGED_AT];
    }

    public function filterable(): bool
    {
        return false;
    }

    public function history(): ?array
    {
        return null;
    }

    public function defaults(): array
    {
        $sourceTable = $this->parent->table();
        $nameColumn = $this->catalog()->nameColumn($sourceTable);
        $foreign = $this->target()[1];

        return array_values(array_filter([
            ['key' => 'base.' . self::CHANGED_AT, 'label' => '更新日時'],
            ...($this->parent->historyNameItems()
                ?? [$nameColumn !== null ? ['key' => "{$foreign}.{$nameColumn}", 'label' => $this->catalog()->label($sourceTable)] : ['key' => "base.{$foreign}", 'label' => $foreign]]),
            ['key' => 'base.field', 'label' => '項目'],
            ['key' => 'computed.old_value', 'label' => '変更前'],
            ['key' => 'computed.new_value', 'label' => '変更後'],
            ['key' => 'base.source', 'label' => '変更元'],
            ['key' => 'user_id.name', 'label' => '利用者'],
        ]));
    }

    /**
     * 行：元の一覧の検索条件に合う行の履歴
     */
    public function scope(Builder $query, string $alias): void
    {
        $query->whereIn("{$alias}.{$this->target()[1]}", $this->parentList()->idQuery());
        // DB確認の画面でない画面は、直近7日の更新日時の行だけ（D-162-01）
        if (($recent = $this->recent()) !== null) {
            [$from, $to] = self::recentBounds($recent);
            $query->whereBetween("{$alias}." . self::CHANGED_AT, [$from, $to]);
        }
    }

    /**
     * 更新日時の条件（日本時間の日付。['from' => 今日の6日前, 'to' => 今日]）。DB確認の画面（/database/ の中）の履歴パネルは、全ての履歴を出すため null（D-162-01）
     *
     * @return array{from: string, to: string}|null
     */
    public function recent(): ?array
    {
        if ($this->parent instanceof BlogosDbList || $this->parent instanceof WordPressDbList) {
            return null;
        }
        $today = Carbon::now(config('blogos.display_timezone', 'Asia/Tokyo'));

        return ['from' => $today->copy()->subDays(self::RECENT_DAYS - 1)->format('Y-m-d'), 'to' => $today->format('Y-m-d')];
    }

    /**
     * 更新日時の条件の両端（日本時間の from の0時〜to の23時59分59秒を、UTC で保存している更新日時の値にする。ListTable::rangeBounds と同じ）
     *
     * @param  array{from: string, to: string}  $recent
     * @return array{0: string, 1: string}
     */
    protected static function recentBounds(array $recent): array
    {
        $timezone = config('blogos.display_timezone', 'Asia/Tokyo');

        return [
            Carbon::parse($recent['from'], $timezone)->startOfDay()->utc()->format('Y-m-d H:i:s'),
            Carbon::parse($recent['to'], $timezone)->endOfDay()->utc()->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * 最初は、更新日時の降順（見出しに ↓ を出す）
     */
    public function defaultSort(): ?array
    {
        return ['base.' . self::CHANGED_AT, 'desc'];
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderByDesc("{$alias}." . self::CHANGED_AT)->orderByDesc("{$alias}.id");
    }

    /**
     * 変更前・変更後：変わった項目の秘密の値を隠し、日時は日本時間に、URL はリンクにする（変更履歴の詳細と同じ）
     */
    public function computed(): array
    {
        $table = $this->table();
        $sourceTable = $this->parent->table();
        $load = fn (string $column) => function (array $ids) use ($table, $sourceTable, $column) {
            return DB::table($table)->whereIn('id', $ids)->get(['id', 'field', $column])
                ->mapWithKeys(function ($row) use ($sourceTable, $column) {
                    $value = $row->{$column};
                    if ($value === null || $value === '') {
                        return [$row->id => null];
                    }
                    // 秘密の値は隠し、日時は日本時間にする（DatabaseTables::display）。長い値も全文を出す（D-155-01）
                    return [$row->id => UrlLink::html(DatabaseTables::display($sourceTable, (string) $row->field, $value))];
                })->all();
        };

        return [
            'old_value' => ['name' => '変更前（日時は日本時間）', 'type' => 'long', 'load' => $load('old_value')],
            'new_value' => ['name' => '変更後（日時は日本時間）', 'type' => 'long', 'load' => $load('new_value')],
        ];
    }

    /**
     * 「検索条件」：元の一覧と同じ。DB確認の画面でない画面は、最後に「更新日時：a〜b」（D-162-01）
     */
    public function fixedConditions(): array
    {
        $conditions = $this->parentList()->conditions();
        if (($recent = $this->recent()) !== null) {
            $conditions[self::CHANGED_AT_LABEL] = DisplayTime::dateRange($recent['from'], $recent['to']);
        }

        return $conditions;
    }

    public function prefix(): string
    {
        return $this->parent->prefix() . 'h_';
    }

    public function emptyText(): string
    {
        return '履歴はありません。';
    }
}
