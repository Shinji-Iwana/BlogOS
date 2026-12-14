<?php

namespace App\Http\Controllers\Images;

use App\Http\Controllers\Concerns\UsesSelectedBlog;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Repositories\ImageRepository;
use App\Support\ListSettings\Definitions\EyecatchList;
use App\Support\ListSettings\ListTable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * カテゴリごとのアイキャッチ（D-32-03）。
 *
 * 技術（カテゴリ）ごとの共通の画像を使う。子のカテゴリに設定がなければ、親のカテゴリの設定を使う。
 * 新しい記事では、このアイキャッチを設定する（記事の作成への組み込みは、HTMLのルールと一緒に行う）。
 * 画面は共通の一覧（条件パネル・一覧パネル）で、行の「編集」で開くポップアップで画像を選び、1カテゴリずつ更新する（D-186-01・D-186-02）。
 */
class EyecatchController extends Controller
{
    use UsesSelectedBlog;

    public function __construct(
        protected ImageRepository $images,
    ) {
    }

    public function index(Request $request)
    {
        $blog = $this->selectedBlog();
        $definition = app(EyecatchList::class);
        $list = new ListTable($definition, $request);

        // ポップアップで選ぶ画像（全部。D-186-02）と、行ごとの今の設定・親の設定・記事で多い画像
        $media = $this->images->selectableMedia($blog->id);
        $ids = $list->rows()->getCollection()->pluck('__id')->map(fn ($id) => (int) $id)->all();
        $rows = [];
        foreach (Category::whereIn('id', $ids)->get(['id', 'name', 'parent_id']) as $category) {
            $inherited = $definition->inherited($category->id);
            $rows[$category->id] = [
                'name'      => $category->name,
                'hasParent' => $category->parent_id !== null,
                'saved'     => $definition->settings()[$category->id] ?? null,
                'parent'    => $inherited !== null ? ['url' => $inherited[0]->source_url, 'from' => $inherited[1]] : null,
            ];
        }

        return view('images.eyecatches', [
            'blog'          => $blog,
            'list'          => $list,
            'eyecatchMedia' => $media->map(fn ($item) => [
                'id'   => $item->id,
                'url'  => $item->source_url,
                'name' => EyecatchList::mediaName($item),
                'size' => "{$item->width}×{$item->height}",
            ])->values()->all(),
            'eyecatchRows'  => $rows,
            'eyecatchUsed'  => $definition->used(),
        ]);
    }

    /**
     * 1カテゴリのアイキャッチを保存する（空なら、設定を外して親のカテゴリの設定を使う。D-186-02）
     */
    public function update(Request $request)
    {
        $blog = $this->selectedBlog();
        $validated = $request->validate([
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('blog_id', $blog->id)->whereNull('wordpress_deleted_at')],
            'media_id'    => ['nullable', 'integer', Rule::exists('media', 'id')->where('blog_id', $blog->id)->whereNull('wordpress_deleted_at')],
        ]);

        $category = Category::findOrFail((int) $validated['category_id']);
        $this->images->setEyecatch($blog->id, $category->id, filled($validated['media_id'] ?? null) ? (int) $validated['media_id'] : null, $request->user()?->id);

        return redirect()->to($this->backUrl($request))->with('status', "「{$category->name}」のアイキャッチを更新しました。");
    }

    /**
     * 開き直す画面（今の検索条件・並び・ページのまま。ほかの画面の URL は使わない）
     */
    protected function backUrl(Request $request): string
    {
        $previous = (string) url()->previous();
        $base = route('images.eyecatches');

        return $previous === $base || str_starts_with($previous, $base . '?') ? $previous : $base;
    }
}
