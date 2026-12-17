<?php

namespace App\Http\Controllers\Articles;

use App\Http\Controllers\Concerns\UsesSelectedBlog;
use App\Http\Controllers\Controller;
use App\Services\Articles\InternalLinkChecker;
use App\Support\SortableList;
use Illuminate\Http\Request;

/**
 * ブログ全体の内部リンクの確認（D-42）。同期で取り出した内部リンクから、リンク切れ・古い URL・孤立記事などを一覧にする。
 */
class InternalLinkCheckController extends Controller
{
    use UsesSelectedBlog;

    public function index(Request $request, InternalLinkChecker $checker)
    {
        $blog = $this->selectedBlog();
        $result = $checker->check($blog);

        return view('articles.link-check', [
            'blog'     => $blog,
            'kinds'    => InternalLinkChecker::KINDS,
            'counts'   => $checker->counts($blog),
            // リンク切れ・古い URL・カテゴリへのリンクの表：種類ごとの共通の表（全○件・見出しでの並べ替え・最初はリンク元の記事の順（↑）・ページ送り。D-193-05）
            'links'    => collect(['broken', 'outdated', 'category'])->mapWithKeys(fn ($kind) => [$kind => new SortableList(
                collect($result['links'])->where('kind', $kind)->values(), $kind . '_links', [
                    'source' => fn ($row) => $row['source']->title_raw ?: '（タイトルなし）',
                    'anchor' => fn ($row) => $row['link']->anchor_text,
                    'url'    => fn ($row) => $row['link']->target_url,
                    'reason' => fn ($row) => $row['reason'],
                ], ['source', 'asc'], $request)]),
            // 孤立記事・ロードマップに載っていない記事・内部リンクがない記事の表：種類ごとの共通の表（全○件・見出しでの並べ替え・最初は記事の順（↑）・ページ送り。D-197-02。以前はたたんだ列挙）
            'articles' => collect(['orphan', 'not_in_roadmap', 'no_outbound'])->mapWithKeys(fn ($kind) => [$kind => new SortableList(
                collect($result['articles'])->where('kind', $kind)->values(), $kind . '_articles', [
                    'article' => fn ($row) => $row['article']->title_raw ?: '（タイトルなし）',
                    'reason'  => fn ($row) => $row['reason'],
                ], ['article', 'asc'], $request)]),
            // リンク切れがある記事の数（まとめて改修するリンクの文）
            'brokenArticles' => collect($result['links'])->where('kind', 'broken')->map(fn ($row) => $row['source']::class . $row['source']->id)->unique()->count(),
        ]);
    }
}
