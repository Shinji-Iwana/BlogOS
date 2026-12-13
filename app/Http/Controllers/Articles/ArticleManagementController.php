<?php

namespace App\Http\Controllers\Articles;

use App\Enums\RelationType;
use App\Http\Controllers\Concerns\UsesSelectedBlog;
use App\Http\Controllers\Controller;
use App\Repositories\ArticleManagementRepository;
use App\Repositories\ArticleRepository;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * 記事同士の関係の登録（BLOGOS_DATABASE.md 9-4、D-08-04）。記事の詳細の「記事同士の関係」パネルから。
 *
 * 管理情報・キーワードの更新は、管理情報詳細の編集のポップアップ（ManagementController::update。D-185）。以前はここの update だった
 */
class ArticleManagementController extends Controller
{
    use UsesSelectedBlog;

    public function __construct(
        protected ArticleRepository $articles,
        protected ArticleManagementRepository $managements,
    ) {
    }

    public function storeRelation(Request $request, string $type, int $id)
    {
        $blog = $this->selectedBlog();
        $article = $this->articles->find($blog->id, $type, $id);
        abort_if($article === null, 404);

        $validated = $request->validate([
            'related_type'  => ['required', Rule::in(array_keys(ArticleRepository::TYPES))],
            'related_id'    => ['required', 'integer'],
            'relation_type' => ['required', Rule::enum(RelationType::class)],
            'sort_order'    => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $related = $this->articles->find($blog->id, $validated['related_type'], (int) $validated['related_id']);
        if ($related === null || ($related::class === $article::class && $related->id === $article->id)) {
            return back()->withErrors(['related_id' => '関係先の記事が正しくありません。']);
        }

        $this->managements->addRelation($article, $related, RelationType::from($validated['relation_type']), (int) ($validated['sort_order'] ?? 0), $request->user()?->id);

        return redirect()->route('articles.show', ['type' => $type, 'id' => $id])->with('status', '関係を追加しました。');
    }

    public function destroyRelation(Request $request, string $type, int $id, int $relationId)
    {
        $blog = $this->selectedBlog();
        $article = $this->articles->find($blog->id, $type, $id);
        abort_if($article === null, 404);

        abort_unless($this->managements->removeRelation($article, $relationId, $request->user()?->id), 404);

        return redirect()->route('articles.show', ['type' => $type, 'id' => $id])->with('status', '関係を削除しました。');
    }
}
