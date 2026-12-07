<?php

namespace App\Http\Controllers\Tags;

use App\Enums\PushResourceType;
use App\Http\Controllers\Concerns\UsesSelectedBlog;
use App\Http\Controllers\Controller;
use App\Models\Tag;
use App\Repositories\TermRepository;
use App\Services\Push\PushException;
use App\Services\Push\TermPushService;
use App\Support\ListSettings\Definitions\TagArticleList;
use App\Support\ListSettings\Definitions\TagList;
use App\Support\ListSettings\ListTable;
use App\Support\Slug;
use Illuminate\Http\Request;

/**
 * タグの一覧・詳細・新規の登録・更新・削除（D-161-01。カテゴリの画面 Categories\CategoryController と同じ形）。URL は /tags の下にまとめる。
 *   一覧 GET /tags、詳細 GET /tags/{id}、新規の登録 POST /tags、更新 PUT /tags/{id}、削除 DELETE /tags/{id}
 * 一覧のパネルの新規のアイコンから、タグのポップアップを新規のモードで開き、WordPress にタグを作る。カテゴリと違い、企画（AI）のアイコンはない。
 * 詳細の「詳細」パネルの編集・削除のポップアップから、WordPress のタグを更新・削除する（WORDPRESS_API 21-3・22章。以前は /terms/tags/{id}/edit の TermController）。
 */
class TagController extends Controller
{
    use UsesSelectedBlog;

    public function __construct(
        protected TermPushService $pushService,
        protected TermRepository $terms,
    ) {
    }

    /**
     * タグの一覧。条件パネル・一覧パネルの表は、表示項目の設定で決める（一覧の定義は App\Support\ListSettings\Definitions\TagList）
     */
    public function index(Request $request)
    {
        return view('tags.index', [
            'blog' => $this->selectedBlog(),
            'list' => new ListTable(app(TagList::class), $request),
        ]);
    }

    /**
     * タグの詳細。「詳細」パネルの下に、このタグが付いた投稿（関連記事。一覧パネルと同じ部品）
     */
    public function show(Request $request, int $id)
    {
        $record = $this->findTag($id);

        return view('tags.show', [
            'record'          => $record,
            'fields'          => TermPushService::FIELDS[PushResourceType::Tag->value],
            'current'         => $this->pushService->currentValues($record),
            'linkedPostCount' => $this->terms->linkedPostCount($record),
            'articles'        => new ListTable(app(TagArticleList::class)->forTag($record), $request),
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
            'approved'           => ['accepted'],
        ], [
            'values.name.required' => '名前を入れてください。',
            'approved.accepted'    => '登録の内容を確認し、承認してください。',
        ]);
        $values = $validated['values'];

        // 同じスラッグのタグがあれば作らない（読める形と符号化した形は同じとみなす。D-29）
        $slug = trim((string) ($values['slug'] ?? ''));
        if ($slug !== '' && Tag::where('blog_id', $blog->id)->existing()->get(['slug'])->contains(fn (Tag $tag) => Slug::same($tag->slug, $slug))) {
            return back()->withErrors(['values.slug' => "スラッグ「{$slug}」のタグは、既にあります。"])->withInput();
        }

        try {
            $tag = $this->pushService->createTag($blog, $values['name'], $slug, $request->user()?->id, $values['description'] ?? null);
        } catch (PushException $e) {
            return back()->withErrors(['push' => $e->getMessage()])->withInput();
        }

        return redirect()->route('tags.show', ['id' => $tag->id])
            ->with('status', "タグ「{$tag->name}」を WordPress に作りました。");
    }

    /**
     * 編集のポップアップから送る。画面を開いた時点の値（base）と、反映の直前の WordPress の最新の値を比べて競合を確かめる。
     * 誤り・反映できなかったときは、入力（_form を含む）を持って戻り、ポップアップを開いたままにして出す（D-128-03）
     */
    public function update(Request $request, int $id)
    {
        $record = $this->findTag($id);

        $validated = $request->validate([
            'values'             => ['required', 'array'],
            'values.name'        => ['sometimes', 'required', 'string', 'max:200'],
            'values.slug'        => ['sometimes', 'nullable', 'string', 'max:200'],
            'values.description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'base'               => ['required', 'array'],
            'approved'           => ['accepted'],
        ], [
            'approved.accepted' => '反映の内容を確認し、承認してください。',
        ]);

        // スラッグを変えると、タグのページの URL が変わるため、確認を必須にする（D-53）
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
        $record = $this->findTag($id);

        $request->validate([
            'confirmed'  => ['accepted'],
            'confirm_id' => ['required', 'string'],
        ]);

        if (trim((string) $request->input('confirm_id')) !== (string) $record->wordpress_id) {
            return back()->withErrors(['confirm_id' => '入力した ID が、タグの ID と一致しません。']);
        }

        try {
            $operation = $this->pushService->delete($record, $request->user()?->id);
        } catch (PushException $e) {
            return back()->withErrors(['push' => $e->getMessage()]);
        }

        return redirect()->route('push-operations.show', ['id' => $operation->id]);
    }

    /**
     * 選んでいるブログのタグ（なければ 404）
     */
    private function findTag(int $id): Tag
    {
        $record = $this->terms->find($this->selectedBlog()->id, 'tags', $id);
        abort_if(! $record instanceof Tag, 404);

        return $record;
    }
}
