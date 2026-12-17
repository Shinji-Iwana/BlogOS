<?php

namespace App\Support\ListSettings;

use App\Support\DatabaseTables;
use App\Support\ListSettings\Definitions\BlogosDbList;
use App\Support\ListSettings\Definitions\CategoryList;
use App\Support\ListSettings\Definitions\WordPressDbList;
use App\Support\WordPressDatabaseTables;

/**
 * 表示項目の設定をする一覧の一覧（一覧のキー => 定義）。表示項目のポップアップの「更新」で、どの一覧の設定かを決める
 */
final class ListDefinitions
{
    /**
     * 一覧のキーが決まっている一覧（画面の主の一覧。D-153-08 の A）
     *
     * @var array<string, class-string<ListDefinition>>
     */
    public const FIXED = [
        'categories'             => CategoryList::class,
        'login-histories'        => Definitions\LoginHistoryList::class,
        'wordpress-sync-runs'    => Definitions\SyncRunList::class,
        'google-fetch-runs'      => Definitions\GoogleFetchRunList::class,
        'pagespeed-runs'         => Definitions\PageSpeedRunList::class,
        'scheduled-task-runs'    => Definitions\ScheduledTaskRunList::class,
        'notices'                => Definitions\NoticeList::class,
        'ai-generations'         => Definitions\AiGenerationList::class,
        'ai-batches'             => Definitions\AiBatchList::class,
        'ai-price-changes'       => Definitions\AiPriceChangeList::class,
        // AIの費用と残高（OpenAI）の「登録の記録」パネル（D-182-01）
        'ai-credit-entries'      => Definitions\AiCreditEntryList::class,
        'blogs'                  => Definitions\BlogList::class,
        'blog-histories'         => Definitions\BlogHistoryList::class,
        'blog-setting-histories' => Definitions\BlogSettingHistoryList::class,
        'articles-posts'         => Definitions\PostList::class,
        'articles-pages'         => Definitions\PageList::class,
        'drafts'                 => Definitions\DraftList::class,
        // 編集案の画面の「履歴」パネル（D-184-03）
        'draft-histories'        => Definitions\DraftHistoryList::class,
        'push-operations'        => Definitions\PushOperationList::class,
        // 投稿詳細・固定ページ詳細の「反映記録」パネル（D-189-02）
        'article-push-operations' => Definitions\ArticlePushOperationList::class,
        // 投稿詳細・固定ページ詳細の「品質評価」「紹介している教材」「記事同士の関係」パネル（D-193-01）
        'article-evaluations'    => Definitions\ArticleEvaluationList::class,
        'article-materials'      => Definitions\ArticleMaterialList::class,
        'article-relations'      => Definitions\ArticleRelationList::class,
        // 投稿詳細・固定ページ詳細の「AI実行履歴」「PageSpeed Insights測定履歴」パネル（D-194-02・D-194-03）
        'article-ai-generations' => Definitions\ArticleAiGenerationList::class,
        'article-pagespeed-runs' => Definitions\ArticlePageSpeedRunList::class,
        // 編集案の画面の「指摘と対応」パネル（D-194-05）
        'draft-revision-findings' => Definitions\DraftRevisionFindingList::class,
        'material-candidates'     => Definitions\MaterialCandidateList::class,
        // インデックスの登録状態の画面（D-193-03）
        'index-statuses'         => Definitions\IndexStatusList::class,
        'category-articles'      => Definitions\CategoryArticleList::class,
        'category-suggestions'   => Definitions\CategorySuggestionList::class,
        'topic-suggestions'      => Definitions\TopicSuggestionList::class,
        'affiliate-programs'     => Definitions\AffiliateProgramList::class,
        // アフィリエイト提携先詳細の教材・記事（投稿）・記事（固定ページ）のパネル（D-160-03）
        'program-materials'      => Definitions\ProgramMaterialList::class,
        'program-posts'          => Definitions\ProgramPostList::class,
        'program-pages'          => Definitions\ProgramPageList::class,
        // タグ一覧・タグ詳細の関連記事（D-161-01）
        'tags'                   => Definitions\TagList::class,
        'tag-articles'           => Definitions\TagArticleList::class,
        // 管理情報一覧・管理情報詳細の「履歴」パネル（D-185-01・D-185-03）
        'managements'            => Definitions\ManagementList::class,
        'management-histories'   => Definitions\ManagementHistoryList::class,
        // カテゴリごとのアイキャッチ（D-186-01）
        'eyecatches'             => Definitions\EyecatchList::class,
        // 定期実行の詳細の「履歴」パネル（D-189-05）
        'scheduled-task-detail-runs' => Definitions\ScheduledTaskDetailRunList::class,
    ];

    /** DB確認の画面の一覧（テーブルごと）のキーの頭 */
    public const BLOGOS_DB = 'database.blogos-db.';

    public const WORDPRESS_DB = 'database.wordpress-db.';

    public static function find(string $key): ?ListDefinition
    {
        // 履歴パネルの一覧：{元の一覧のキー}.histories（元の一覧に変更履歴のテーブルがあるときだけ。D-153-12）
        if (str_ends_with($key, Definitions\HistoryList::SUFFIX)) {
            $parent = self::find(substr($key, 0, -strlen(Definitions\HistoryList::SUFFIX)));

            return $parent !== null && $parent->history() !== null ? new Definitions\HistoryList($parent) : null;
        }
        if (isset(self::FIXED[$key])) {
            return app(self::FIXED[$key]);
        }
        // BlogOS の DB のテーブルの一覧：database.blogos-db.{テーブル}
        if (str_starts_with($key, self::BLOGOS_DB)) {
            $table = substr($key, strlen(self::BLOGOS_DB));

            return DatabaseTables::exists($table) ? new BlogosDbList($table) : null;
        }
        // WordPress の DB のテーブルの一覧：database.wordpress-db.{DB}.{テーブル}（DB の名前・テーブル名に「.」は使えない）
        if (str_starts_with($key, self::WORDPRESS_DB)) {
            $parts = explode('.', substr($key, strlen(self::WORDPRESS_DB)));

            return count($parts) === 2 && app(WordPressDatabaseTables::class)->exists($parts[0], $parts[1]) ? new WordPressDbList($parts[0], $parts[1]) : null;
        }

        return null;
    }
}
