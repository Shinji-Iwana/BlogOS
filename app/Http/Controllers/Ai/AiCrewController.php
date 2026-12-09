<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Support\AiCrewCatalog;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * 画面「AI稼働状況」（メニューの「管理 → AI稼働状況」。全ブログ共通。D-169-01）。
 *
 * ・一覧（/ai/crew）：トップページの AI の稼働状況の役ごとに、動いているときの画像と状態（立案中など）を並べる
 * ・詳細（/ai/crew/{member}）：役の画像と、その役が受け持つ実行元（実行モード・どこから実行するか）
 * ・詳細仕様（/ai/crew/{member}/{source}）：実行元の役割・指示の中身・テンプレート（中身も）・改修の案（まだ決めていない）
 * 中身は App\Support\AiCrewCatalog（DB は読まない）。
 */
class AiCrewController extends Controller
{
    /** 1ページの件数（一覧の共通の決まり。D-98） */
    protected const PER_PAGE = 50;

    public function index(Request $request)
    {
        return view('ai.crew.index', [
            'members' => $this->paginate(AiCrewCatalog::members(), $request),
        ]);
    }

    public function show(Request $request, string $member)
    {
        $crew = AiCrewCatalog::member($member);
        abort_if($crew === null, 404);

        return view('ai.crew.show', [
            'crew'    => $crew,
            'sources' => $this->paginate(AiCrewCatalog::sources($member), $request),
        ]);
    }

    public function source(string $member, string $source)
    {
        $crew = AiCrewCatalog::member($member);
        $detail = $crew ? AiCrewCatalog::source($member, $source) : null;
        abort_if($detail === null, 404);

        return view('ai.crew.source', ['crew' => $crew, 'source' => $detail]);
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    protected function paginate(array $items, Request $request): LengthAwarePaginator
    {
        $page = max(1, (int) $request->query('page', 1));

        return new LengthAwarePaginator(
            array_slice($items, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
            count($items),
            self::PER_PAGE,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );
    }
}
