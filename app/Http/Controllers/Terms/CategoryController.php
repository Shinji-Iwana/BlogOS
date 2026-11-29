<?php

namespace App\Http\Controllers\Terms;

use App\Http\Controllers\Concerns\UsesSelectedBlog;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\Push\PushException;
use App\Services\Push\TermPushService;
use App\Services\Terms\CategoryTreeService;
use App\Support\Slug;
use Illuminate\Http\Request;

/**
 * カテゴリの一覧（D-53）。更新は、各カテゴリの編集の画面（TermController）で行う。
 * 一覧のパネルの新規のアイコンから、カテゴリのポップアップを新規のモードで開き、WordPress にカテゴリを作る（D-141-02）。
 */
class CategoryController extends Controller
{
    use UsesSelectedBlog;

    public function __construct(
        protected CategoryTreeService $tree,
        protected TermPushService $pushService,
    ) {
    }

    public function index()
    {
        $blog = $this->selectedBlog();

        return view('terms.categories', [
            'blog'       => $blog,
            'categories' => $this->tree->tree($blog),
            // 新規のポップアップの親カテゴリの選択肢（一覧と同じ親子の順。D-141-01）
            'parents'    => $this->tree->parentOptions($blog),
        ]);
    }

    /**
     * 新規のポップアップから送る。承認してから WordPress に作る（反映記録に残す）。
     * 誤り・作れなかったときは、入力（_form を含む）を持って戻り、ポップアップを開いたままにして出す（D-128-03 と同じ）
     */
    public function store(Request $request)
    {
        $blog = $this->selectedBlog();

        $validated = $request->validate([
            'values.name'        => ['required', 'string', 'max:200'],
            'values.slug'        => ['nullable', 'string', 'max:200'],
            'values.description' => ['nullable', 'string', 'max:10000'],
            'values.parent'      => ['nullable', 'integer', 'min:0'],
            'approved'           => ['accepted'],
        ], [
            'values.name.required' => '名前を入れてください。',
            'approved.accepted'    => '登録の内容を確認し、承認してください。',
        ]);
        $values = $validated['values'];

        // 同じスラッグのカテゴリがあれば作らない（読める形と符号化した形は同じとみなす。D-29）
        $slug = trim((string) ($values['slug'] ?? ''));
        if ($slug !== '' && Category::where('blog_id', $blog->id)->existing()->get(['slug'])->contains(fn (Category $category) => Slug::same($category->slug, $slug))) {
            return back()->withErrors(['values.slug' => "スラッグ「{$slug}」のカテゴリは、既にあります。"])->withInput();
        }
        $parentId = (int) ($values['parent'] ?? 0);
        $parent = $parentId > 0 ? Category::where('blog_id', $blog->id)->existing()->where('wordpress_id', $parentId)->first() : null;
        if ($parentId > 0 && $parent === null) {
            return back()->withErrors(['values.parent' => '親カテゴリが見つかりません。'])->withInput();
        }

        try {
            $category = $this->pushService->createCategory($blog, $values['name'], $slug, $parent, $request->user()?->id, $values['description'] ?? null);
        } catch (PushException $e) {
            return back()->withErrors(['push' => $e->getMessage()])->withInput();
        }

        return redirect()->route('terms.edit', ['type' => 'categories', 'id' => $category->id])
            ->with('status', "カテゴリ「{$category->name}」を WordPress に作りました。");
    }
}
