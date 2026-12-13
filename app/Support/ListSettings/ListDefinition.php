<?php

namespace App\Support\ListSettings;

use App\Repositories\BlogRepository;
use App\Support\DatabaseTables;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * 一覧の表示項目の設定をする一覧の定義（画面の一覧ごとに1つ。D-153。docs/BLOGOS_UI.md 3-9）。
 *
 * 一覧の対象のテーブルと、行の絞り方（選択中のブログなど）・決まった並び・最初の設定（今の画面と同じ列。⑦）・計算した項目（④）を決める。
 * 選べる1対1・1対多のテーブルは、テーブルのつながり（Catalog）から ListTable が作る。
 */
abstract class ListDefinition
{
    /**
     * 設定を残すキー（system_settings の list_columns.{キー}）。画面の一覧ごとに別（C）
     */
    abstract public function key(): string;

    /**
     * 一覧の名前（ポップアップの説明に出す。例：カテゴリ一覧）
     */
    abstract public function title(): string;

    /**
     * 一覧の対象のテーブル
     */
    abstract public function table(): string;

    /**
     * 最初の設定（設定を保存していないときの表示項目。今の画面と同じ列・今の条件の項目を検索可。⑦）。
     * ID（主キー）は、書かなくても左端に入る
     *
     * @return list<array{key: string, label?: string|null, search?: bool}>
     */
    abstract public function defaults(): array;

    public function catalog(): Catalog
    {
        return app(BlogosCatalog::class);
    }

    /** この一覧の URL の引数（ListTable が渡す。条件を引き継いで開いた一覧では、元の一覧の引数） */
    private ?Request $request = null;

    public function setRequest(Request $request): static
    {
        $this->request = $request;

        return $this;
    }

    /**
     * この一覧の URL の引数（行の絞り方で使う。例：DB確認の画面の column・value）
     */
    protected function request(): Request
    {
        return $this->request ?? request();
    }

    /**
     * ID（主キー）のほかに外せない項目の列（一覧の対象のテーブルの列。ID の次に、この順で並べる。例：変更履歴の更新日時）
     *
     * @return list<string>
     */
    public function fixedColumns(): array
    {
        return [];
    }

    /**
     * 条件パネルで絞れるか（履歴パネルの一覧は、元の一覧の条件を使うため絞らない。表示項目のポップアップに「検索可」を出さない）
     */
    public function filterable(): bool
    {
        return true;
    }

    /**
     * 変更履歴のテーブル（[履歴のテーブル, 履歴の元を指す列]。なければ null）。あれば、一覧パネルの下に履歴パネルを出す（D-153-12）
     *
     * @return array{0: string, 1: string}|null
     */
    public function history(): ?array
    {
        return $this->catalog() instanceof BlogosCatalog ? DatabaseTables::history($this->table()) : null;
    }

    /**
     * 履歴パネルの最初の設定で、元の行を示す項目（変更履歴のテーブルから見た項目のキーと見出しの一覧）。
     * null なら、元の行の名前の項目（名前の列がなければ、元の行を指す列）。例：記事の管理情報は、名前の列がないため記事のタイトル（D-185-02）
     *
     * @return list<array{key: string, label: string}>|null
     */
    public function historyNameItems(): ?array
    {
        return null;
    }

    /**
     * 一覧に出す行の絞り方（例：選択中のブログ・WordPress で削除されたものを除く）。$alias は一覧の対象のテーブルの別名
     */
    public function scope(Builder $query, string $alias): void
    {
    }

    /**
     * 見出しで並べ替えていないときの並び（同じ値の行の並びにも使う）。既定は主キーの降順（新しい順）
     */
    public function defaultOrder(Builder $query, string $alias): void
    {
        $key = $this->catalog()->primaryKey($this->table());
        if ($key !== null) {
            $query->orderByDesc("{$alias}.{$key}");
        }
    }

    /**
     * 見出しで並べ替えていないときの並びを、項目の並べ替えとして見せる（[項目のキー, asc|desc]。見出しに ↑・↓ を出す。D-153-14）。
     * null なら、defaultOrder の並び（見出しに ↑・↓ を出さない）
     *
     * @return array{0: string, 1: string}|null
     */
    public function defaultSort(): ?array
    {
        return null;
    }

    /**
     * 計算した項目（④）。キー => [name：日本語名、type：型、sql：値を読む SQL（別名 => SQL。並べ替え・検索に使う）、
     * load：sql がないときに、行の主キーの一覧から値を読む、filter：条件パネルの欄の形（省略時は型から決める。null なら検索可にできない）、format：セルに出す形]
     *
     * @return array<string, array{name: string, type: string, sql?: Closure(string): string, load?: Closure, filter?: string|null, format?: Closure}>
     */
    public function computed(): array
    {
        return [];
    }

    /**
     * セルに出す形を、項目ごとに決める（項目のキー => (値, 行) => 出す値）。決めていない項目は、型から決める
     *
     * @return array<string, Closure(mixed, object): mixed>
     */
    public function formats(): array
    {
        return [];
    }

    /**
     * 決まった値の、値 => 意味を、項目ごとに決める（項目のキー => [値 => 意味]）。決めていない項目は、列の説明（「値：意味」）から決める。
     * 決めた項目は、条件パネルで選ぶ欄（複数選べる）になる
     *
     * @return array<string, array<string, string>>
     */
    public function choices(): array
    {
        return [];
    }

    /**
     * 列挙型（label() を持つもの）の、値 => 名前（choices() に使う）
     *
     * @param  class-string<\BackedEnum>  $enum
     * @return array<string, string>
     */
    protected static function enumChoices(string $enum): array
    {
        $choices = [];
        foreach ($enum::cases() as $case) {
            $choices[(string) $case->value] = $case->label();
        }

        return $choices;
    }

    /** @var int|null 選択中のブログの ID（0 はブログなし） */
    private ?int $selectedBlogId = null;

    /**
     * 選択中のブログの ID（なければ 0）。1回の表示の中で使い回す
     */
    protected function selectedBlogId(): int
    {
        if ($this->selectedBlogId === null) {
            $this->selectedBlogId = (int) (app(BlogRepository::class)->findSelected()?->id ?? 0);
        }

        return $this->selectedBlogId;
    }

    /**
     * 選択中のブログの行だけにする（ブログがなければ、行を出さない）
     */
    protected function scopeSelectedBlog(Builder $query, string $alias): void
    {
        $query->where("{$alias}.blog_id", $this->selectedBlogId());
    }

    /**
     * 行の色（行の主キー => class。例：要対応の行は row-danger）。表に出す行の分だけ、まとめて決める
     *
     * @param  list<int|string>  $ids
     * @return array<int|string, string>
     */
    public function rowClasses(array $ids): array
    {
        return [];
    }

    /** @var array<string, Collection<int|string, Model>> 読んだモデル（1回の表示の中で使い回す） */
    private array $models = [];

    /**
     * 表に出す行のモデル（主キー => モデル）。計算した項目で、モデルの値（日本語の名前など）を出すときに使う
     *
     * @param  class-string<Model>  $class
     * @param  list<int|string>  $ids
     * @param  list<string>  $with
     * @return Collection<int|string, Model>
     */
    protected function models(string $class, array $ids, array $with = []): Collection
    {
        $key = $class . '|' . implode(',', $ids) . '|' . implode(',', $with);

        return $this->models[$key] ??= $class::with($with)->whereIn((new $class)->getKeyName(), $ids)->get()->keyBy(fn (Model $model) => $model->getKey());
    }

    /**
     * 計算した項目の load：行のモデルから値を作る（主キー => 値）
     *
     * @param  class-string<Model>  $class
     * @param  Closure(Model): mixed  $value
     * @param  list<string>  $with
     */
    protected function perModel(string $class, Closure $value, array $with = []): Closure
    {
        return fn (array $ids) => $this->models($class, $ids, $with)->map(fn (Model $model) => $value($model))->all();
    }

    /**
     * 選ぶ欄に出さないテーブル（キー）。例：計算した項目で同じ値を出すもの
     *
     * @return list<string>
     */
    public function hiddenSources(): array
    {
        return [];
    }

    /**
     * テーブルの日本語名を、一覧ごとに決める（キー => 名前）
     *
     * @return array<string, string>
     */
    public function sourceLabels(): array
    {
        return [];
    }

    /**
     * 行の詳細の画面の URL（ID のリンクと、1対1のテーブルの名前の項目のリンク）。既定は DB確認の画面の詳細
     */
    public function recordUrl(string $table, mixed $id): ?string
    {
        return $this->catalog()->recordUrl($table, $id);
    }

    /**
     * 最初に開いたとき（条件パネルで検索していないとき）の検索の条件（URL の f と同じ形：項目のキー => 値。D-153-16）。
     * 項目の条件として使うため、条件パネルの欄は選んだ状態になり、「検索条件」の表には項目の名前と値が出る。
     * 例：編集案一覧は、状態が作業中・確認待ち。関連のパネルから開いた DB確認の一覧は、その列の値
     *
     * @return array<string, mixed>
     */
    public function presetFilters(): array
    {
        return [];
    }

    /**
     * DB のアイコンから DB確認の一覧を開くときに、いつも付ける条件（URL の f と同じ形：DB確認の一覧の項目のキー => 値）。
     * scope で決まった値に絞っている列を、開く先でも同じ値にする（例：子カテゴリ案一覧は、種類が子カテゴリの案。D-156-03）。
     * 開く先に、その項目がない・検索できないときは付けない（ListTable::carryUrl）
     *
     * @return array<string, mixed>
     */
    public function carriedFilters(): array
    {
        return [];
    }

    /**
     * 「検索条件」の表の、項目の条件より上に出すもの（項目名 => 値）。履歴パネル（元の一覧と同じ「検索条件」を出す）と、
     * 詳細の画面の中の、条件パネルのない一覧（例：カテゴリ詳細の関連記事の「カテゴリ：名前」。D-154-02）だけが使う。ほかの一覧は使わない（「検索条件」の表は、いつも実在する項目の名前と値。条件は presetFilters で項目の条件にする。D-153-16）
     *
     * @return array<string, string>
     */
    public function fixedConditions(): array
    {
        return [];
    }

    /**
     * 行がないときの文
     */
    public function emptyText(): string
    {
        return '条件に合うデータがありません。';
    }

    /**
     * URL の引数の頭（1つの画面に一覧が2つあるときに分ける。②）
     */
    public function prefix(): string
    {
        return '';
    }

    /**
     * 条件パネルの「検索」で残す、この画面の URL の引数（例：DB確認の画面の column・value）
     *
     * @return list<string>
     */
    public function keepParams(): array
    {
        return [];
    }
}
