<?php

namespace App\Http\Controllers\Categories;

use App\Enums\PushResourceType;
use App\Enums\SuggestionStatus;
use App\Http\Controllers\Concerns\UsesSelectedBlog;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\TopicSuggestion;
use App\Repositories\ArticleRepository;
use App\Repositories\TermRepository;
use App\Services\Push\PushException;
use App\Services\Push\TermPushService;
use App\Services\Terms\CategoryTreeService;
use App\Support\ListPage;
use App\Support\Slug;
use Illuminate\Http\Request;

/**
 * カテゴリの一覧・詳細・新規の登録・更新・削除（D-53・D-143-01・D-144-02）。URL は /categories の下にまとめる。
 *   一覧 GET /categories、詳細 GET /categories/{id}、新規の登録 POST /categories、更新 PUT /categories/{id}、削除 DELETE /categories/{id}
 * 一覧のパネルの新規のアイコンから、カテゴリのポップアップを新規のモードで開き、WordPress にカテゴリを作る（D-141-02）。
 * 詳細の「詳細」パネルの編集・削除のポップアップから、WordPress のカテゴリを更新・削除する（WORDPRESS_API 21-3・22章。以前はタグ・メディアと同じ TermController。D-144-02）。
 */
class CategoryController extends Controller
{
    use UsesSelectedBlog;

    public function __construct(
        protected CategoryTreeService $tree,
        protected TermPushService $pushService,
        protected TermRepository $terms,
        protected ArticleRepository $articles,
    ) {
    }

    /**
     * カテゴリの一覧。条件の「親カテゴリ」（?parent=カテゴリの ID）を指定すると、そのカテゴリと子・孫だけを出す（D-145-01）。
     * 初めて開いたときは指定なし（全てのカテゴリ）
     */
    public function index(Request $request)
    {
        $blog = $this->selectedBlog();
        $filterParents = $this->tree->filterParents($blog);
        $parentFilter = $request->filled('parent') ? $filterParents->firstWhere('id', (int) $request->query('parent')) : null;
        // 「絞り込み条件」の表の値は、親からたどった名前（pathName）。一覧から取ったものは親を読み込めないため、1件で読み直す
        $parentFilter = $parentFilter ? Category::find($parentFilter->id) : null;

        return view('categories.index', [
            'blog'          => $blog,
            'categories'    => $parentFilter ? $this->tree->branch($blog, $parentFilter) : $this->tree->tree($blog),
            // 新規のポップアップの親カテゴリの選択肢（一覧と同じ親子の順。D-141-01）
            'parents'       => $this->tree->parentOptions($blog),
            // 条件の「親カテゴリ」の選択肢（子カテゴリを持つカテゴリ）と、指定したカテゴリ
            'filterParents' => $filterParents,
            'parentFilter'  => $parentFilter,
        ]);
    }

    /**
     * カテゴリの詳細（以前は /terms/categories/{id}/edit。タグ・メディアと同じ画面だったものを切り分けた。D-143-01）
     */
    public function show(int $id)
    {
        $blog = $this->selectedBlog();
        $record = $this->findCategory($id);

        return view('categories.show', [
            'record'          => $record,
            'fields'          => TermPushService::FIELDS[PushResourceType::Category->value],
            'current'         => $this->pushService->currentValues($record),
            // 親カテゴリの選択肢は、カテゴリの一覧と同じ親子の順（自分と、自分の子・孫は除く。D-141-01）
            'parents'         => $this->tree->parentOptions($blog, $record),
            'linkedPostCount' => $this->terms->linkedPostCount($record),
            // スラッグを変えたときに URL が変わる記事（D-53）
            'slugImpact'      => $this->tree->slugImpact($record),
            // 関連記事：このカテゴリが付いた投稿（一覧の「記事」の数と同じ。WordPress 側で削除されたものは除く。公開日の新しい順。D-145-02）
            'posts'           => $this->articles->paginate($blog->id, 'posts', ['category_ids' => [$record->id]], ListPage::PER_PAGE),
        ]);
    }

    /**
     * 新規のポップアップから送る。承認してから WordPress に作る（反映記録に残す）。
     * 誤り・作れなかったときは、入力（_form を含む）を持って戻り、ポップアップを開いたままにして出す（D-128-03 と同じ）。
     * 子カテゴリ案の「登録」から送ったとき（suggestion_id）は、作った後にその案を「採用」にし、子カテゴリ案の画面に戻る（D-152-01）
     */
    public function store(Request $request)
    {
        $blog = $this->selectedBlog();

        $validated = $request->validate([
            'values.name'        => ['required', 'string', 'max:200'],
            'values.slug'        => ['nullable', 'string', 'max:200'],
            'values.description' => ['nullable', 'string', 'max:10000'],
            'values.parent'      => ['nullable', 'integer', 'min:0'],
            'suggestion_id'      => ['nullable', 'integer'],
            'approved'           => ['accepted'],
        ], [
            'values.name.required' => '名前を入れてください。',
            'approved.accepted'    => '登録の内容を確認し、承認してください。',
        ]);
        $values = $validated['values'];

        // 子カテゴリ案から登録するときは、確認待ちの子カテゴリの案だけ（ほかの画面で採用・見送りにした案では作らない）
        $suggestion = null;
        if (! empty($validated['suggestion_id'])) {
            $suggestion = TopicSuggestion::where('blog_id', $blog->id)->where('type', 'category')->find($validated['suggestion_id']);
            if ($suggestion === null || $suggestion->status !== SuggestionStatus::Pending) {
                return back()->withErrors(['suggestion_id' => 'この子カテゴリの案は、もう確認待ちではありません。画面を開き直してください。'])->withInput();
            }
        }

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

        if ($suggestion !== null) {
            $suggestion->update(['status' => SuggestionStatus::Accepted, 'reviewed_by' => $request->user()?->id, 'reviewed_at' => now()]);

            return redirect()->route('categories.suggestions.index')
                ->with('status', "カテゴリ「{$category->name}」を WordPress に作り、子カテゴリの案「{$suggestion->title}」を採用にしました。");
        }

        return redirect()->route('categories.show', ['id' => $category->id])
            ->with('status', "カテゴリ「{$category->name}」を WordPress に作りました。");
    }

    /**
     * 編集のポップアップから送る。画面を開いた時点の値（base）と、反映の直前の WordPress の最新の値を比べて競合を確かめる。
     * 誤り・反映できなかったときは、入力（_form を含む）を持って戻り、ポップアップを開いたままにして出す（D-128-03）
     */
    public function update(Request $request, int $id)
    {
        $record = $this->findCategory($id);

        $validated = $request->validate([
            'values'             => ['required', 'array'],
            'values.name'        => ['sometimes', 'required', 'string', 'max:200'],
            'values.slug'        => ['sometimes', 'nullable', 'string', 'max:200'],
            'values.description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'values.parent'      => ['sometimes', 'integer', 'min:0'],
            'base'               => ['required', 'array'],
            'approved'           => ['accepted'],
        ], [
            'approved.accepted' => '反映の内容を確認し、承認してください。',
        ]);

        // スラッグを変えると、カテゴリのページと、そのカテゴリ・子カテゴリの全記事の URL が変わるため、確認を必須にする（D-53）
        if (array_key_exists('slug', $validated['values']) && ! Slug::same($validated['values']['slug'], $request->input('base.slug'))
            && ! $request->boolean('slug_change_confirmed')) {
            return back()->withErrors(['slug_change_confirmed' => 'スラッグを変えると URL が変わります。影響を確認し、「URL が変わることを理解したうえで変更します」にチェックを入れてください。'])->withInput();
        }

        try {
            $operation = $this->pushService->update($record, $validated['values'], $request->input('base', []), $request->user()?->id);
        } catch (PushException $e) {
            return back()->withErrors(['push' => $e->getMessage()])->withInput();
        }

        return redirect()->route('push-operations.show', ['id' => $operation->id]);
    }

    /**
     * 共通の削除のポップアップから送る。取り消せない操作のため、WordPress ID を入力させて確かめる（前後の空白は無視。D-125-01・D-128-04）。
     * 違うときは、開いた画面に戻り、画面の上にエラーを出す
     */
    public function destroy(Request $request, int $id)
    {
        $record = $this->findCategory($id);

        $request->validate([
            'confirmed'  => ['accepted'],
            'confirm_id' => ['required', 'string'],
        ]);

        if (trim((string) $request->input('confirm_id')) !== (string) $record->wordpress_id) {
            return back()->withErrors(['confirm_id' => '入力した ID が、カテゴリの ID と一致しません。']);
        }

        try {
            $operation = $this->pushService->delete($record, $request->user()?->id);
        } catch (PushException $e) {
            return back()->withErrors(['push' => $e->getMessage()]);
        }

        return redirect()->route('push-operations.show', ['id' => $operation->id]);
    }

    /**
     * 選んでいるブログのカテゴリ（なければ 404）
     */
    private function findCategory(int $id): Category
    {
        $record = $this->terms->find($this->selectedBlog()->id, 'categories', $id);
        abort_if(! $record instanceof Category, 404);

        return $record;
    }
}
