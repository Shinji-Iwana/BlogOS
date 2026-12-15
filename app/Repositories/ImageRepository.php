<?php

namespace App\Repositories;

use App\Enums\ImageKind;
use App\Enums\ImageOrigin;
use App\Enums\ImageStatus;
use App\Models\Category;
use App\Models\CategoryEyecatch;
use App\Models\Image;
use App\Models\Media;
use App\Support\ListPage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 画像（images）と、カテゴリごとのアイキャッチ（category_eyecatches）。D-32。
 */
class ImageRepository
{
    /**
     * 画面「画像」の一覧（1ページ最大50件。新しい順。D-98-01・D-102-05）。
     * BlogOS の画像（images）に、BlogOS の画像とつながっていない WordPress のメディアの画像（media）を合わせて出す（D-191-01）。
     * 並びは、画像は作った日時、メディアは WordPress にアップロードした日時の新しい順。
     * メディアには種類・状態がないため、種類か状態で絞り込んだときは出さない。
     * 行は Image か Media。
     *
     * @return LengthAwarePaginator<int, Image|Media>
     */
    public function listForBlog(int $blogId, ?ImageKind $kind = null, ?ImageStatus $status = null, ?ImageOrigin $origin = null): LengthAwarePaginator
    {
        $images = DB::table('images')->where('blog_id', $blogId)
            ->when($kind, fn ($query) => $query->where('kind', $kind->value))
            ->when($status, fn ($query) => $query->where('status', $status->value))
            ->when($origin === ImageOrigin::Blogos, fn ($query) => $query->whereNull('media_id'))
            ->when($origin === ImageOrigin::Registered, fn ($query) => $query->whereNotNull('media_id'))
            ->when($origin === ImageOrigin::WordPress, fn ($query) => $query->whereRaw('1 = 0'))
            ->selectRaw("'image' as item_type, id, created_at as listed_at");

        if ($kind === null && $status === null && in_array($origin, [null, ImageOrigin::WordPress], true)) {
            $images->unionAll($this->unlinkedMedia($blogId)->selectRaw("'media' as item_type, id, coalesce(wordpress_date, created_at) as listed_at"));
        }

        $page = $images->orderByDesc('listed_at')->orderByDesc('id')->paginate(ListPage::PER_PAGE)->withQueryString();

        $rows = collect($page->items());
        $loadedImages = Image::with(['media:id,wordpress_id,source_url', 'variantOf:id,title'])
            ->whereIn('id', $rows->where('item_type', 'image')->pluck('id'))->get()->keyBy('id');
        $loadedMedia = Media::whereIn('id', $rows->where('item_type', 'media')->pluck('id'))->get()->keyBy('id');

        return $page->setCollection($rows->map(fn ($row) => $row->item_type === 'image' ? $loadedImages[$row->id] : $loadedMedia[$row->id])->values());
    }

    /**
     * BlogOS の画像とつながっていない、このブログの WordPress のメディアの画像（WordPress で削除したものは除く）
     */
    protected function unlinkedMedia(int $blogId): \Illuminate\Database\Query\Builder
    {
        return DB::table('media')->where('blog_id', $blogId)->whereNull('wordpress_deleted_at')->where('mime_type', 'like', 'image/%')
            ->whereNotIn('id', DB::table('images')->whereNotNull('media_id')->select('media_id'));
    }

    public function findForBlog(int $blogId, int $id): ?Image
    {
        return Image::with(['media', 'variantOf', 'variants', 'generations' => fn ($query) => $query->latest('id')->limit(10)])
            ->where('blog_id', $blogId)
            ->find($id);
    }

    public function create(array $attributes): Image
    {
        return Image::create($attributes);
    }

    // ---- カテゴリごとのアイキャッチ ----

    /**
     * @return Collection<int, CategoryEyecatch> category_id をキーにする
     */
    public function eyecatches(int $blogId): Collection
    {
        return CategoryEyecatch::with('media:id,wordpress_id,title_raw,source_url,width,height')->where('blog_id', $blogId)->get()->keyBy('category_id');
    }

    public function setEyecatch(int $blogId, int $categoryId, ?int $mediaId, ?int $userId): void
    {
        if ($mediaId === null) {
            CategoryEyecatch::where('blog_id', $blogId)->where('category_id', $categoryId)->delete();

            return;
        }

        CategoryEyecatch::updateOrCreate(['category_id' => $categoryId], ['blog_id' => $blogId, 'media_id' => $mediaId, 'updated_by' => $userId]);
    }

    /**
     * カテゴリのアイキャッチ（設定がなければ、親のカテゴリをたどる）
     */
    public function eyecatchFor(Category $category): ?Media
    {
        $current = $category;
        for ($depth = 0; $depth < 10 && $current !== null; $depth++) {
            $setting = CategoryEyecatch::with('media')->where('category_id', $current->id)->first();
            if ($setting?->media !== null) {
                return $setting->media;
            }
            $current = $current->parent_id ? Category::find($current->parent_id) : null;
        }

        return null;
    }

    /**
     * 既存の記事で、カテゴリごとにいちばん多く使われているアイキャッチ（登録の目安）
     *
     * @return array<int, array{media_id: int, count: int}> category_id をキーにする
     */
    public function usedEyecatches(int $blogId): array
    {
        $rows = DB::table('post_categories')
            ->join('posts', 'posts.id', '=', 'post_categories.post_id')
            ->join('media', fn ($join) => $join->on('media.wordpress_id', '=', 'posts.wordpress_featured_media_id')->on('media.blog_id', '=', 'posts.blog_id'))
            ->where('posts.blog_id', $blogId)
            ->whereNull('posts.wordpress_deleted_at')
            ->where('posts.wordpress_featured_media_id', '>', 0)
            ->selectRaw('post_categories.category_id, media.id as media_id, COUNT(*) as used')
            ->groupBy('post_categories.category_id', 'media.id')
            ->orderByDesc('used')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[$row->category_id] ??= ['media_id' => (int) $row->media_id, 'count' => (int) $row->used];
        }

        return $result;
    }

    /**
     * 選べる WordPress の画像（カテゴリごとのアイキャッチ。WordPress の番号の新しい順。
     * 上限なしで全部。ポップアップで、全○件・画像の並び・ページ送りで出す。D-186-02）
     *
     * @return Collection<int, Media>
     */
    public function selectableMedia(int $blogId): Collection
    {
        return Media::where('blog_id', $blogId)->whereNull('wordpress_deleted_at')->where('mime_type', 'like', 'image/%')
            ->orderByDesc('wordpress_id')->get(['id', 'wordpress_id', 'title_raw', 'source_url', 'width', 'height', 'alt_text']);
    }
}
