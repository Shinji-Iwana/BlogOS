<?php

namespace App\Support\ListSettings\Definitions;

use App\Enums\GoogleIndexCategory;
use App\Models\GoogleIndexStatus;
use App\Support\DisplayTime;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\HtmlString;

/**
 * インデックスの登録状態（/google/index-status）の記事の一覧（D-193-01。以前は決まった列の表と、表示件数の行）。
 *
 * 行：選択中のブログの、公開中の記事の登録状態のうち、登録済み以外（分類ごとの件数のリンクで、分類を選んだときはその分類。URL の category）。
 * 並べ替えていないときは、分類の順（見出しの「分類」に ↑。同じ分類は記事のタイトルの順）。行ごとの「AIで改修案を作る」は、表示項目の外の右端の列。
 * 条件パネル・履歴パネルは出さない（分類は、上のパネルの分類ごとの件数のリンクで選ぶ）。
 * 最初の設定（⑦）：ID・記事（計算した項目）・分類（調べられなかったときは、その理由も）・最後に Google が読んだ日時・調べた日時・前の分類（変化した日も。以前の表と同じ）
 */
final class IndexStatusList extends ListDefinition
{
    public function key(): string
    {
        return 'index-statuses';
    }

    public function title(): string
    {
        return 'インデックスの登録状態';
    }

    public function table(): string
    {
        return 'google_index_statuses';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'computed.article', 'label' => '記事'],
            ['key' => 'base.category', 'label' => '分類'],
            ['key' => 'base.last_crawl_at', 'label' => '最後に Google が読んだ日時'],
            ['key' => 'base.inspected_at', 'label' => '調べた日時'],
            ['key' => 'base.previous_category', 'label' => '前の分類'],
        ];
    }

    public function filterable(): bool
    {
        return false;
    }

    public function history(): ?array
    {
        return null;
    }

    /**
     * 選んだ分類（URL の category。なければ null＝登録済み以外）
     */
    public function category(): ?GoogleIndexCategory
    {
        return GoogleIndexCategory::tryFrom((string) $this->request()->query('category'));
    }

    public function scope(Builder $query, string $alias): void
    {
        $this->scopeSelectedBlog($query, $alias);
        // 公開中の記事だけ
        $query->where(fn (Builder $q) => $q
            ->whereExists(fn (Builder $e) => $e->from('posts')->whereColumn('posts.id', "{$alias}.post_id")->where('posts.status', 'publish'))
            ->orWhereExists(fn (Builder $e) => $e->from('pages')->whereColumn('pages.id', "{$alias}.page_id")->where('pages.status', 'publish')));
        $category = $this->category();
        if ($category !== null) {
            $query->where("{$alias}.category", $category->value);
        } else {
            $query->where(fn (Builder $q) => $q->whereNull("{$alias}.category")->orWhere("{$alias}.category", '!=', GoogleIndexCategory::Indexed->value));
        }
    }

    public function defaultOrder(Builder $query, string $alias): void
    {
        // 分類の順（調べられなかったものは後ろ）、同じ分類は記事のタイトルの順
        $query->orderByRaw("{$alias}.category is null")->orderBy("{$alias}.category")
            ->orderByRaw("coalesce((select title_raw from posts where posts.id = {$alias}.post_id), (select title_raw from pages where pages.id = {$alias}.page_id))");
    }

    public function defaultSort(): ?array
    {
        return ['base.category', 'asc'];
    }

    public function computed(): array
    {
        return [
            // 記事：記事のタイトル（記事の詳細へのリンク）
            'article' => [
                'name'   => '記事（タイトル）',
                'type'   => 'text',
                'sql'    => fn (string $alias) => "coalesce((select title_raw from posts where posts.id = {$alias}.post_id), (select title_raw from pages where pages.id = {$alias}.page_id))",
                'format' => fn ($value, $row) => $this->articleLink($value, $row),
            ],
        ];
    }

    public function formats(): array
    {
        return [
            // 分類：調べられなかったときは、その理由（赤）
            'base.category' => function ($value, $row) {
                $status = $this->status($row);
                $label = $status?->category?->label() ?? '調べられなかった';

                return $status?->error ? new HtmlString(e($label) . '<br><span class="text-error">' . e($status->error) . '</span>') : $label;
            },
            // 前の分類：変化した日も
            'base.previous_category' => function ($value, $row) {
                $status = $this->status($row);
                if ($status === null || $status->previous_category === null) {
                    return null;
                }

                return $status->previous_category->label() . ($status->category_changed_at ? '（' . DisplayTime::format($status->category_changed_at, DisplayTime::DATE) . ' に変化）' : '');
            },
        ];
    }

    public function choices(): array
    {
        return [
            'base.category'          => self::enumChoices(GoogleIndexCategory::class),
            'base.previous_category' => self::enumChoices(GoogleIndexCategory::class),
        ];
    }

    /**
     * 「検索条件」の表：分類
     */
    public function fixedConditions(): array
    {
        return ['分類' => $this->category()?->label() ?? '登録済み以外'];
    }

    /**
     * DB のアイコン：分類を選んでいるときは、その分類
     */
    public function carriedFilters(): array
    {
        $category = $this->category();

        return $category !== null ? ['base.category' => [$category->value]] : [];
    }

    public function keepParams(): array
    {
        return ['category'];
    }

    public function emptyText(): string
    {
        return 'ありません。';
    }

    /** @var \Illuminate\Support\Collection<int, GoogleIndexStatus>|null 表に出す行の登録状態（rowClasses で、ページの行の分をまとめて読む） */
    protected ?\Illuminate\Support\Collection $statuses = null;

    /**
     * 行の色はない。表に出す行の登録状態を、まとめて読んでおく（セルの形を決めるときに、行ごとに DB を読まないため。一覧パネルは、セルより先にこれを呼ぶ）
     */
    public function rowClasses(array $ids): array
    {
        $this->statuses = $this->models(GoogleIndexStatus::class, $ids);

        return [];
    }

    /**
     * 行の登録状態（記事のリンク・分類の理由・前の分類に使う）
     */
    public function status(object $row): ?GoogleIndexStatus
    {
        $id = $row->__id ?? null;
        if ($id === null) {
            return null;
        }

        return $this->statuses?->get($id) ?? GoogleIndexStatus::find($id);
    }

    protected function articleLink(mixed $value, object $row): HtmlString|string|null
    {
        $status = $this->status($row);
        if ($status === null) {
            return $value;
        }

        return new HtmlString('<a href="' . e(route('articles.show', ['type' => $status->post_id ? 'posts' : 'pages', 'id' => $status->post_id ?? $status->page_id])) . '">' . e((string) ($value ?: '（タイトルなし）')) . '</a>');
    }
}
