<?php

namespace App\Support;

use App\Services\ThemeService;

/**
 * ヘッダーの下のメニューバー（D-56）。
 *
 * ログイン後の全画面のヘッダーの下に出し、どの画面からでも開けるようにする。
 * 種類（英字の札と名前）ごとに、押すと項目が開く。新しい項目は、ここに1行を加える。
 * 各画面への入口（記事・収益・画像・分析・管理。「AI」は D-189 でなくした）は App\Support\DashboardLinks に置き、メニューの前に並べる（D-167-01）。
 */
class MenuItems
{
    /**
     * route（と params・fragment）は開く画面。modal は、押したときに画面を移らずに開くポップアップの id（layouts/header）。
     * modal だけの項目は、画面を移らない。theme は、出すテーマ（なければ、どのテーマでも出す）。children は、押すと横に開く、下の階層の項目（同じ形）。
     * （以前の、押すと確認してから処理を送る項目（post。メニューの「即時実行」。D-63-09）は、なくした。D-180-02）
     *
     * @var list<array{key: string, code: string, label: string, links: list<array{label: string, route?: string, params?: array, fragment?: string, modal?: string, theme?: string, children?: list<array>}>}>
     */
    public const GROUPS = [
        // 履歴（D-69。項目の名前は画面の名前と同じ。D-63-15。順は D-63-26）。押すと画面を開く（トップページでは、横の画面のパネルに開く）
        ['key' => 'history', 'code' => 'HISTORY', 'label' => '履歴', 'links' => [
            // アクティビティログ（D-77。全ての作業の記録を新しい順に）
            ['label' => 'アクティビティログ', 'route' => 'activities.index'],
            // ログイン履歴（D-63-13。以前は設定の画面の「セキュリティ」から開いた）
            ['label' => 'ログイン履歴', 'route' => 'login.histories.index'],
            // ブログ情報の同期履歴（D-63-16。以前はトップページの「管理」の「ブログ変更履歴一覧」から開いた）
            ['label' => 'ブログ情報の同期履歴', 'route' => 'blogs.histories.index'],
            ['label' => 'WordPressとの同期履歴', 'route' => 'wordpress.sync-runs.index'],
            // WordPress反映履歴（D-170-05。以前は「記事」の中。選択中のブログの画面のため、ブログを選んでいるときだけ出す）
            ['label' => 'WordPress反映履歴', 'route' => 'push-operations.index', 'blog' => true],
            // Googleとの同期履歴（D-63-19。以前は画面「Google連携」の取得の記録）
            ['label' => 'Googleとの同期履歴', 'route' => 'google.fetch-runs.index'],
            // PageSpeed Insightsとの同期履歴（D-78）
            ['label' => 'PageSpeed Insightsとの同期履歴', 'route' => 'pagespeed.runs.index'],
            // OpenAI API料金表との同期履歴（D-63-27。以前はAIの設定の画面の「料金表の変更の記録」）
            ['label' => 'OpenAI API料金表との同期履歴', 'route' => 'ai.prices.history'],
            // AI実行履歴・AIまとめて実行履歴（D-170-01・D-170-03。以前は「AI」の中の「AI実行記録」「AIのまとめて実行」。ブログを選んでいるときだけ出す）
            ['label' => 'AI実行履歴', 'route' => 'ai.generations.index', 'blog' => true],
            ['label' => 'AIまとめて実行履歴', 'route' => 'ai.batches.index', 'blog' => true],
            ['label' => '定期実行履歴', 'route' => 'scheduled-tasks.runs'],
        ]],
        // 設定（順は D-63-26）
        ['key' => 'setting', 'code' => 'SETTING', 'label' => '設定', 'links' => [
            // 押すとテーマ切替ポップアップを開く（画面は移らない。D-57）
            ['label' => '画面のテーマ', 'modal' => 'theme-switch-modal'],
            // アニメーション（ironman テーマの設定。ほかのテーマでは動かすものがないため、ironman のときだけ出す。以前は「画面のテーマ」のポップアップの中。D-198）
            ['label' => 'アニメーション', 'route' => 'animations.index', 'theme' => Animations::THEME],
            // ブログ（下の階層。押すとポップアップを開く。D-63-22）
            ['label' => 'ブログ', 'children' => [
                // ブログの登録（以前は画面「ブログ登録」。D-63-21）
                ['label' => 'ブログを登録', 'modal' => 'blog-register-modal'],
                // 選択中のブログの認証情報（以前は画面「認証情報」）
                ['label' => '認証情報', 'modal' => 'blog-credential-modal'],
            ]],
            // Google連携（下の階層。押すとポップアップを開く。以前は画面「Google連携」。D-63-19）
            ['label' => 'Google', 'children' => [
                ['label' => 'アカウント', 'modal' => 'google-account-modal'],
                ['label' => 'Google Analytics 4', 'modal' => 'google-ga4-modal'],
                ['label' => 'Search Console', 'modal' => 'google-search-console-modal'],
                ['label' => 'AdSense', 'modal' => 'google-adsense-modal'],
            ]],
            // OpenAI の設定（下の階層。D-61。名前は D-63-24）
            ['label' => 'OpenAI', 'children' => [
                // 残高・課金の登録ポップアップ（D-62）は、画面「AIの費用と残高（OpenAI）」の「残高の見込み」パネルの編集・新規のアイコンから開く（D-181-01・D-181-02。以前はここの「OpenAIの画面で見た残高を登録」「課金額を登録」）
                // AIの費用と残高（D-189。以前はメニューの「AI」の中。ブログを選んでいるときだけ出す）
                ['label' => 'AIの費用と残高', 'route' => 'ai.credits.index', 'blog' => true],
                // 押すと音声操作ポップアップを開く（画面は移らない）
                ['label' => '音声操作', 'modal' => 'voice-settings-modal'],
            ]],
            // 定期実行（押すと、画面「定期実行」の一覧を開く。設定は詳細の画面の編集のアイコン、今すぐ実行は一覧・詳細の「即時実行」ボタン。D-180-01）。
            // 以前の下の階層（定期実行ごとの設定のポップアップ。D-63）と、「即時実行」（D-63-09）はなくした
            ['label' => '定期実行', 'route' => 'scheduled-tasks.index'],
        ]],
        // 情報（D-63-11。項目の名前は画面の名前と同じ。D-63-15）。押すと画面を開く（トップページでは、横の画面のパネルに開く）
        ['key' => 'info', 'code' => 'INFO', 'label' => '情報', 'links' => [
            // XServer情報（D-71。以前の名前は「サーバー情報」。サーバーの基本情報・DB・古い記録の削除・キュー・ファイルの容量）
            ['label' => 'XServer情報', 'route' => 'server.index'],
            ['label' => 'WordPress情報', 'route' => 'wordpress-updates.index'],
            // 「WordPress API情報」はなくした。API確認画面は、WordPress情報のパネル「API」から開く（D-176-01）
            // OpenAI API料金表情報（D-63-28。以前はAIの設定の画面の「API実行の料金表」）
            ['label' => 'OpenAI API料金表情報', 'route' => 'ai.prices.index'],
            // PageSpeed Insights情報は、メニューの「管理」の「AI稼働状況」の下に移した（D-179-03。App\Support\DashboardLinks）
        ]],
    ];

    /**
     * 出すメニュー（URL を付ける）。並びは、各画面への入口（記事・収益・画像・分析・管理。App\Support\DashboardLinks）、
     * その後に履歴・設定・情報（D-167-01。入口は以前はトップページのパネルだった）。
     * 入口の blog が true の項目は、ブログを選んでいるときだけ出す（下の階層の項目も。D-189）。項目のない種類は出さない
     *
     * @return list<array{key: string, code: string, label: string, links: list<array{label: string, url: string, modal: string|null, children: list<array>}>}>
     */
    public static function groups(bool $hasSelectedBlog = true): array
    {
        $groups = [];
        foreach (DashboardLinks::GROUPS as $group) {
            $links = array_values(array_filter($group['links'], fn (array $link) => ! $link['blog'] || $hasSelectedBlog));
            if ($links !== []) {
                $groups[] = ['key' => $group['key'], 'code' => $group['code'], 'label' => $group['label'], 'links' => self::links($links, $hasSelectedBlog)];
            }
        }

        foreach (self::GROUPS as $group) {
            // blog が true の項目（選択中のブログの画面）は、ブログを選んでいるときだけ、theme のある項目は、そのテーマのときだけ出す（D-170-01・D-198）
            $links = array_values(array_filter($group['links'], fn (array $link) => (! ($link['blog'] ?? false) || $hasSelectedBlog)
                && (! isset($link['theme']) || $link['theme'] === app(ThemeService::class)->current())));
            $groups[] = [
                'key'   => $group['key'],
                'code'  => $group['code'],
                'label' => $group['label'],
                'links' => self::links($links, $hasSelectedBlog),
            ];
        }

        return $groups;
    }

    /**
     * 項目に URL を付ける（下の階層も。下の階層の blog が true の項目は、ブログを選んでいるときだけ出す）
     */
    protected static function links(array $links, bool $hasSelectedBlog = true): array
    {
        return array_map(fn (array $link) => [
            'label'    => $link['label'],
            'url'      => isset($link['route']) ? route($link['route'], $link['params'] ?? []) . (isset($link['fragment']) ? '#' . $link['fragment'] : '') : '#',
            'modal'    => $link['modal'] ?? null,
            'children' => self::links(array_values(array_filter($link['children'] ?? [], fn (array $child) => ! ($child['blog'] ?? false) || $hasSelectedBlog)), $hasSelectedBlog),
        ], $links);
    }
}
