<?php

namespace App\Http\Controllers;

use App\Models\Notice;
use App\Services\Notices\NoticeService;
use App\Support\ListSettings\Definitions\NoticeList;
use App\Support\ListSettings\ListTable;
use Illuminate\Http\Request;

/**
 * お知らせ（ヘッダーのお知らせのボタン・メニューの「履歴 → お知らせ」。D-74）。全ブログ共通のため、ブログを選んでいなくても開ける。
 */
class NoticeController extends Controller
{
    public function __construct(
        protected NoticeService $notices,
    ) {
    }

    /**
     * お知らせの記録の条件パネル・一覧パネルは、表示項目の設定で決める（D-153。NoticeList）。
     * 確認済みにするチェックは、行ごとの操作の列（右端。③）。確認済みのお知らせには出さない
     */
    public function index(Request $request)
    {
        $list = new ListTable(app(NoticeList::class), $request);
        $ids = collect($list->rows()->items())->pluck('__id')->all();

        return view('notices.index', [
            'list'         => $list,
            'confirmedIds' => Notice::whereIn('id', $ids)->whereNotNull('confirmed_at')->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'checkedAt' => $this->notices->lastCheckedAt(),
            // ヘッダーの数（確認済みにした後、横の画面のパネルの中から、トップページのヘッダーの数も直すため）
            'openCount' => $this->notices->openCount(),
        ]);
    }

    /**
     * チェックを入れたお知らせを確認済みにする（一覧からは消さない）
     */
    public function confirm(Request $request)
    {
        $validated = $request->validate([
            'ids'   => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ], [
            'ids.required' => '確認済みにするお知らせを選んでください。',
        ]);

        $count = $this->notices->confirm(array_map('intval', $validated['ids']), $request->user()?->id);

        return back()->with('status', "{$count}件のお知らせを確認済みにしました。");
    }
}
