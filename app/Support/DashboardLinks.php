<?php

namespace App\Support;

/**
 * 各画面への入口（D-49-07）。
 *
 * ヘッダーのメニューバーの前半（記事・AI・収益・画像・分析・管理）として出す（App\Support\MenuItems::groups()。D-167-01。
 * 以前はトップページの種類ごとのパネル（blank は「種類：リンク・リンク」の行）だった）。声で開ける画面（VoiceTools）にも使う。
 * 新しい画面を作ったら、ここに1行を加える。
 */
class DashboardLinks
{
    /**
     * 種類ごとの入口。blog が true の入口は、ブログを選んでいるときだけ出す
     *
     * @return list<array{key: string, code: string, label: string, links: list<array{label: string, route: string, params?: array, blog: bool}>}>
     */
    public const GROUPS = [
        ['key' => 'articles', 'code' => 'ARTICLES', 'label' => '記事', 'links' => [
            ['label' => '投稿', 'route' => 'articles.index', 'params' => ['type' => 'posts'], 'blog' => true],
            ['label' => '固定ページ', 'route' => 'articles.index', 'params' => ['type' => 'pages'], 'blog' => true],
            // 管理情報一覧（D-185-01）。管理情報の案の確認は、管理情報一覧の上のリンクから開く（D-185-05。以前はこのメニューの最後）
            ['label' => '管理情報', 'route' => 'managements.index', 'blog' => true],
            ['label' => 'カテゴリ', 'route' => 'categories.index', 'blog' => true],
            ['label' => 'タグ', 'route' => 'tags.index', 'blog' => true],
            ['label' => 'タイトル・メタディスクリプションの改善の候補', 'route' => 'articles.titles', 'blog' => true],
            ['label' => '内部リンクの確認', 'route' => 'links.check', 'blog' => true],
        ]],
        ['key' => 'ai', 'code' => 'AI', 'label' => 'AI', 'links' => [
            ['label' => 'AIで新規記事の案を作る', 'route' => 'ai.generations.create', 'params' => ['mode' => 'new_article'], 'blog' => true],
            ['label' => 'AIの設定', 'route' => 'ai.settings.edit', 'blog' => true],
            ['label' => 'AIの費用と残高', 'route' => 'ai.credits.index', 'blog' => true],
        ]],
        ['key' => 'revenue', 'code' => 'REVENUE', 'label' => '収益', 'links' => [
            ['label' => '教材（書籍・Udemy・スクール・問題集）', 'route' => 'materials.index', 'blog' => true],
            ['label' => 'アフィリエイト提携先', 'route' => 'materials.programs.index', 'blog' => true],
            ['label' => '記事の教材の見直し', 'route' => 'materials.reviews.index', 'blog' => true],
        ]],
        ['key' => 'images', 'code' => 'IMAGES', 'label' => '画像', 'links' => [
            ['label' => '画像（図解・イラスト・アイキャッチ・スクリーンショット）', 'route' => 'images.index', 'blog' => true],
            ['label' => 'カテゴリごとのアイキャッチ', 'route' => 'images.eyecatches', 'blog' => true],
        ]],
        ['key' => 'analytics', 'code' => 'ANALYTICS', 'label' => '分析', 'links' => [
            ['label' => '分析（GA4・Search Console・AdSense）', 'route' => 'analytics.index', 'blog' => true],
            ['label' => '記事の実績と次にやること', 'route' => 'analytics.performance', 'blog' => true],
            ['label' => 'AdSense（推定収益額・残高・広告ユニット）', 'route' => 'analytics.adsense', 'blog' => true],
            ['label' => 'インデックスの登録状態', 'route' => 'google.index-status', 'blog' => true],
            // Google連携の設定は、メニューの「設定 → Google」のポップアップ（D-63-19）
        ]],
        ['key' => 'system', 'code' => 'SYSTEM', 'label' => '管理', 'links' => [
            // 画面「設定」はなくした（D-63-23。以前はヘッダーの「BlogOS」の横にあった。D-60）
            // WordPress情報はメニューの「情報 → WordPress情報」、定期実行履歴は「履歴 → 定期実行履歴」から開く（D-63-11）。API確認画面は WordPress情報のパネル「API」から（D-176-01。以前の「情報 → WordPress API情報」はなくした）、ブログ情報の同期履歴は「履歴 → ブログ情報の同期履歴」（D-63-16）
            // ブログの登録は、メニューの「設定 → ブログを登録」のポップアップ（D-63-21）
            ['label' => 'ブログ', 'route' => 'blogs.index', 'blog' => false],
            // AI稼働状況（役ごとの画像・実行元・詳細仕様。D-169-01）
            ['label' => 'AI稼働状況', 'route' => 'ai.crew.index', 'blog' => false],
            // PageSpeed Insights情報（D-78。サイト全体のまとめ・多い問題・記事ごとの最新の結果）。以前はメニューの「情報」の最後（D-179-03）
            ['label' => 'PageSpeed Insights情報', 'route' => 'pagespeed.index', 'blog' => false],
            // 取り込んだWordPressのデータ（DB確認）の画面はなくした（D-154-01。BlogOS の DB の画面で見る）
            // サイト内検索は、API確認画面の一覧（WordPress情報のパネル「API」）から開く（D-115-01・D-176-01）
        ]],
    ];
}
