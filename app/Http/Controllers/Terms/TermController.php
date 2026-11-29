<?php

namespace App\Http\Controllers\Terms;

use App\Http\Controllers\Concerns\UsesSelectedBlog;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Repositories\TermRepository;
use App\Services\Push\PushException;
use App\Services\Push\TermPushService;
use App\Services\Terms\CategoryTreeService;
use App\Support\Slug;
use Illuminate\Http\Request;

/**
 * カテゴリ・タグ・メディアの情報の更新と削除（WORDPRESS_API 21-3・22章、D-15-05）。
 * {type} は categories / tags / media。
 */
class TermController extends Controller
{
    use UsesSelectedBlog;

    public function __construct(
        protected TermRepository $terms,
        protected TermPushService $pushService,
        protected CategoryTreeService $categoryTree,
    ) {
    }

    public function edit(string $type, int $id)
    {
        $blog = $this->selectedBlog();
        $record = $this->terms->find($blog->id, $type, $id);
        abort_if($record === null, 404);

        return view('terms.edit', [
            'type'            => $type,
            'record'          => $record,
            'fields'          => TermPushService::FIELDS[TermPushService::typeOf($record)->value],
            'current'         => $this->pushService->currentValues($record),
            // 親カテゴリの選択肢は、カテゴリの一覧と同じ親子の順（自分と、自分の子・孫は除く。D-141-01）
            'parents'         => $record instanceof Category ? $this->categoryTree->parentOptions($blog, $record) : collect(),
            'linkedPostCount' => $this->terms->linkedPostCount($record),
            // スラッグを変えたときに URL が変わる記事（カテゴリだけ。D-53）
            'slugImpact'      => $record instanceof Category ? $this->categoryTree->slugImpact($record) : null,
        ]);
    }

    /**
     * 編集のポップアップから送る。誤り・反映できなかったときは、入力（_form を含む）を持って戻り、ポップアップを開いたままにして出す（D-128-03）
     */
    public function update(Request $request, string $type, int $id)
    {
        $blog = $this->selectedBlog();
        $record = $this->terms->find($blog->id, $type, $id);
        abort_if($record === null, 404);

        $validated = $request->validate([
            'values'             => ['required', 'array'],
            'values.name'        => ['sometimes', 'required', 'string', 'max:200'],
            'values.slug'        => ['sometimes', 'nullable', 'string', 'max:200'],
            'values.description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'values.parent'      => ['sometimes', 'integer', 'min:0'],
            'values.title'       => ['sometimes', 'nullable', 'string', 'max:1000'],
            'values.alt_text'    => ['sometimes', 'nullable', 'string', 'max:1000'],
            'values.caption'     => ['sometimes', 'nullable', 'string', 'max:10000'],
            'base'               => ['required', 'array'],
            'approved'           => ['accepted'],
        ], [
            'approved.accepted' => '反映の内容を確認し、承認してください。',
        ]);

        // スラッグを変えると URL が変わる（カテゴリは、そのカテゴリ・子カテゴリの全記事の URL も）ため、確認を必須にする（D-53）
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

    public function destroy(Request $request, string $type, int $id)
    {
        $blog = $this->selectedBlog();
        $record = $this->terms->find($blog->id, $type, $id);
        abort_if($record === null, 404);

        $request->validate([
            'confirmed'  => ['accepted'],
            'confirm_id' => ['required', 'string'],
        ]);

        // 取り消せない操作のため、共通の削除のポップアップで WordPress ID を入力させて確かめる（前後の空白は無視。D-125-01・D-128-04）。
        // 違うときは、開いた画面に戻り、画面の上にエラーを出す（記事の削除と同じ）
        if (trim((string) $request->input('confirm_id')) !== (string) $record->wordpress_id) {
            return back()->withErrors(['confirm_id' => '入力した ID が、' . ['categories' => 'カテゴリ', 'tags' => 'タグ', 'media' => 'メディア'][$type] . 'の ID と一致しません。']);
        }

        try {
            $operation = $this->pushService->delete($record, $request->user()?->id);
        } catch (PushException $e) {
            return back()->withErrors(['push' => $e->getMessage()]);
        }

        return redirect()->route('push-operations.show', ['id' => $operation->id]);
    }
}
