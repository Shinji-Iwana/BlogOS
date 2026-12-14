<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\Category;
use App\Models\Media;
use App\Repositories\BlogRepository;
use App\Repositories\ImageRepository;
use App\Services\Terms\CategoryTreeService;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * カテゴリごとのアイキャッチ（/images/eyecatches）の一覧（D-186-01）。
 *
 * 行：選択中のブログのカテゴリ（WordPress で削除されたものを除く。設定のないカテゴリも出す）。並べ替えていないときは、カテゴリ一覧と同じ親子の順。
 * アイキャッチの設定（category_eyecatches）は、カテゴリと1対1でつながる。変更履歴のテーブルがないため、履歴パネルは出さない。
 * 最初の設定（⑦）：ID・親カテゴリ（検索可）・名前（検索可）・記事（記事の数）・今の記事で多い画像・アイキャッチ（今の設定）。
 * 行ごとの操作（「編集」。アイキャッチのポップアップを開く）は、表示項目の外で、いつも右端。
 */
final class EyecatchList extends ListDefinition
{
    /** @var array<int, array{media_id: int, count: int}>|null 今の記事で多い画像（カテゴリの ID => 画像と記事の数） */
    private ?array $used = null;

    /** @var Collection<int, Media>|null 表に出す画像（media の ID => 画像） */
    private ?Collection $media = null;

    /** @var array<int, int>|null アイキャッチの設定（カテゴリの ID => media の ID） */
    private ?array $settings = null;

    /** @var Collection<int, Category>|null 選択中のブログのカテゴリ（親をたどるため） */
    private ?Collection $categories = null;

    public function __construct(
        protected BlogRepository $blogs,
        protected CategoryTreeService $tree,
        protected ImageRepository $images,
    ) {
    }

    public function key(): string
    {
        return 'eyecatches';
    }

    public function title(): string
    {
        return 'カテゴリごとのアイキャッチ一覧';
    }

    public function table(): string
    {
        return 'categories';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.id'],
            ['key' => 'parent_id.name', 'label' => '親カテゴリ', 'search' => true],
            ['key' => 'base.name', 'search' => true],
            ['key' => 'computed.posts', 'label' => '記事'],
            ['key' => 'computed.used'],
            ['key' => 'computed.eyecatch'],
        ];
    }

    public function scope(Builder $query, string $alias): void
    {
        $query->where("{$alias}.blog_id", $this->selectedBlogId())->whereNull("{$alias}.wordpress_deleted_at");
    }

    /**
     * 親子の順（カテゴリ一覧と同じ。CategoryTreeService::tree）
     */
    public function defaultOrder(Builder $query, string $alias): void
    {
        $blog = $this->blogs->findSelected();
        $ids = $blog !== null ? $this->tree->tree($blog)->pluck('id')->map(fn ($id) => (int) $id)->all() : [];
        if ($ids !== []) {
            $query->orderByRaw("field({$alias}.id, " . implode(',', $ids) . ')');
        }
        $query->orderBy("{$alias}.id");
    }

    /**
     * アイキャッチの設定は、カテゴリの変更履歴とは別のため、履歴パネルは出さない（D-186-01）
     */
    public function history(): ?array
    {
        return null;
    }

    public function computed(): array
    {
        return [
            // 記事の数（カテゴリ一覧と同じ。D-145-02）
            'posts' => [
                'name' => '記事の数',
                'type' => 'number',
                'sql'  => fn (string $alias) => "(select count(*) from post_categories as pc join posts as p on p.id = pc.post_id where pc.category_id = {$alias}.id and p.wordpress_deleted_at is null)",
            ],
            // 今の記事で多い画像：このカテゴリの記事で、いちばん多く使われているアイキャッチ（ImageRepository::usedEyecatches と同じ数え方）。
            // 並べ替えは、その画像を使っている記事の数（SQL の値は数。セルは画像のため、型は文字にして左に寄せる。検索はしない）
            'used' => [
                'name'   => '今の記事で多い画像',
                'type'   => 'text',
                'sql'    => fn (string $alias) => '(select count(*) from post_categories as pc join posts as p on p.id = pc.post_id'
                    . ' join media as m on m.wordpress_id = p.wordpress_featured_media_id and m.blog_id = p.blog_id'
                    . " where pc.category_id = {$alias}.id and p.wordpress_deleted_at is null and p.wordpress_featured_media_id > 0"
                    . ' group by m.id order by count(*) desc limit 1)',
                'filter' => null,
                'format' => fn ($value, $row) => $this->usedCell((int) ($row->__id ?? 0)),
            ],
            // アイキャッチ（今の設定）：設定した画像。設定がなければ、親のカテゴリの設定を使う（実際に使う親の画像を薄く出す）。
            // 並べ替えは、設定した画像の WordPress の番号（今の記事で多い画像と同じく、型は文字。検索はしない）
            'eyecatch' => [
                'name'   => 'アイキャッチ',
                'type'   => 'text',
                'sql'    => fn (string $alias) => "(select m.wordpress_id from category_eyecatches as ce join media as m on m.id = ce.media_id where ce.category_id = {$alias}.id)",
                'filter' => null,
                'format' => fn ($value, $row) => $this->eyecatchCell((int) ($row->__id ?? 0)),
            ],
        ];
    }

    /**
     * 記事の数・アイキャッチは計算した項目で出すため、投稿とカテゴリのつながり・アイキャッチの設定は選ぶ欄に出さない
     */
    public function hiddenSources(): array
    {
        return ['post_categories@category_id', 'category_eyecatches@category_id'];
    }

    public function sourceLabels(): array
    {
        return [
            'parent_id'            => '親カテゴリ',
            'categories@parent_id' => '子カテゴリ',
        ];
    }

    /**
     * カテゴリは、カテゴリの詳細（/categories/{id}）を開く。ほかのテーブルは、DB確認の画面の詳細
     */
    public function recordUrl(string $table, mixed $id): ?string
    {
        return $table === 'categories' ? route('categories.show', ['id' => $id]) : parent::recordUrl($table, $id);
    }

    public function emptyText(): string
    {
        return '条件に合うカテゴリがありません（同期すると取り込みます）。';
    }

    /**
     * 今の記事で多い画像（カテゴリの ID => [media の ID, 記事の数]）。「編集」のポップアップでも使う
     *
     * @return array<int, array{media_id: int, count: int}>
     */
    public function used(): array
    {
        return $this->used ??= $this->images->usedEyecatches($this->selectedBlogId());
    }

    /**
     * アイキャッチの設定（カテゴリの ID => media の ID）
     *
     * @return array<int, int>
     */
    public function settings(): array
    {
        return $this->settings ??= $this->images->eyecatches($this->selectedBlogId())->map(fn ($setting) => (int) $setting->media_id)->all();
    }

    /**
     * 親のカテゴリをたどって、実際に使う画像（[画像, 設定しているカテゴリの名前]。ImageRepository::eyecatchFor と同じ。なければ null）
     *
     * @return array{0: Media, 1: string}|null
     */
    public function inherited(int $categoryId): ?array
    {
        $this->categories ??= Category::where('blog_id', $this->selectedBlogId())->get(['id', 'name', 'parent_id'])->keyBy('id');
        $current = $this->categories->get($this->categories->get($categoryId)?->parent_id);
        for ($depth = 0; $depth < 10 && $current !== null; $depth++) {
            $media = $this->mediaFor($this->settings()[$current->id] ?? null);
            if ($media !== null) {
                return [$media, $current->name];
            }
            $current = $this->categories->get($current->parent_id);
        }

        return null;
    }

    protected function mediaFor(?int $mediaId): ?Media
    {
        if ($mediaId === null) {
            return null;
        }
        $this->media ??= Media::whereIn('id', array_unique([...array_column($this->used(), 'media_id'), ...array_values($this->settings())]))
            ->get(['id', 'wordpress_id', 'title_raw', 'source_url', 'width', 'height'])->keyBy('id');

        return $this->media->get($mediaId);
    }

    protected function usedCell(int $categoryId): ?HtmlString
    {
        $used = $this->used()[$categoryId] ?? null;
        $media = $this->mediaFor($used['media_id'] ?? null);
        if ($media === null) {
            return null;
        }

        return new HtmlString('<span class="eyecatch-used"><img src="' . e($media->source_url) . '" alt="" loading="lazy"><span>' . $used['count'] . '記事</span></span>');
    }

    protected function eyecatchCell(int $categoryId): HtmlString
    {
        $media = $this->mediaFor($this->settings()[$categoryId] ?? null);
        if ($media !== null) {
            return new HtmlString('<span class="eyecatch-view"><img src="' . e($media->source_url) . '" alt="" loading="lazy"><span class="eyecatch-view-name">'
                . e(self::mediaName($media)) . '<br><span class="text-muted">' . $media->width . '×' . $media->height . '</span></span></span>');
        }
        $inherited = $this->inherited($categoryId);
        if ($inherited !== null) {
            return new HtmlString('<span class="eyecatch-view is-parent"><img src="' . e($inherited[0]->source_url) . '" alt="" loading="lazy"><span class="eyecatch-view-name text-muted">'
                . '親のカテゴリの設定を使う<br>（「' . e($inherited[1]) . '」の画像）</span></span>');
        }
        $hasParent = $this->categories->get($categoryId)?->parent_id !== null;

        return new HtmlString('<span class="eyecatch-view is-parent"><span class="eyecatch-view-name text-muted">親のカテゴリの設定を使う<br>（'
            . ($hasParent ? '親にも設定がない' : '親のカテゴリがない') . 'ため、アイキャッチは付きません）</span></span>');
    }

    /**
     * 画像の名前（#WordPress の番号 タイトル。タイトルがなければファイル名）
     */
    public static function mediaName(Media $media): string
    {
        return '#' . $media->wordpress_id . ' ' . ($media->title_raw ?: basename((string) $media->source_url));
    }
}
