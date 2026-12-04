<?php

namespace App\Http\Controllers;

use App\Support\ListSettings\ListDefinitions;
use App\Support\ListSettings\ListSettingStore;
use App\Support\ListSettings\ListTable;
use Illuminate\Http\Request;

/**
 * 一覧の表示項目の設定（D-153。docs/BLOGOS_UI.md 3-9）。一覧のパネルの設定（歯車）のアイコンのポップアップの「更新」から送る。
 * ブログごとではなく、BlogOS 全体の設定（画面の一覧ごとに1つ。system_settings）。WordPress は変えない。
 */
class ListSettingController extends Controller
{
    /**
     * 表示項目を保存し、開いていた画面に戻る（知らない項目は除き、ID は一番上に置く。ListSettingStore::normalize）
     */
    public function update(Request $request, string $key)
    {
        $definition = ListDefinitions::find($key);
        abort_if($definition === null, 404);

        $validated = $request->validate([
            'settings' => ['required', 'json'],
        ], [
            'settings.required' => '表示項目を送れませんでした。画面を開き直してください。',
            'settings.json'     => '表示項目を送れませんでした。画面を開き直してください。',
        ]);
        $settings = json_decode($validated['settings'], true);
        abort_unless(is_array($settings) && array_is_list($settings), 422);

        ListSettingStore::save(new ListTable($definition, $request), $settings, $request->user()?->id);

        return back()->with('status', "{$definition->title()}の表示項目を更新しました。");
    }
}
