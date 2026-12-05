<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\LoginHistoryService;
use App\Support\ListSettings\Definitions\LoginHistoryList;
use App\Support\ListSettings\ListTable;
use Illuminate\Http\Request;

/**
 * ログイン履歴の確認画面（BLOGOS_DECISIONS.md D-17-03）。
 *
 * 不正なログインの有無を確認するため、成功・失敗・ログアウトを新しい順に表示する。
 */
class LoginHistoryController extends Controller
{
    public function __construct(
        protected LoginHistoryService $loginHistoryService
    ) {
    }

    /**
     * 条件パネル・一覧パネルは、表示項目の設定で決める（D-153。LoginHistoryList）
     */
    public function index(Request $request)
    {
        return view('auth.login-histories.index', [
            'list'   => new ListTable(app(LoginHistoryList::class), $request),
            'latest' => $this->loginHistoryService->latest(),
        ]);
    }
}
