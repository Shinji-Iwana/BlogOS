<?php

namespace App\Support;

use App\Http\Controllers\WordPress\WordPressRecordController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * BlogOS の DB のテーブル（DB確認画面の全テーブルの一覧・詳細。D-80）。
 *
 * テーブルの日本語名・秘密の値の列・変更履歴のテーブルを持ち、列・主キー・外部キーは DB から読む。
 * 取り込んだ WordPress のデータの11テーブルは、その画面（WordPressRecordController）の名前を使う。画面のパネルの中のリンクは、11テーブルの行も、この画面（BlogOS の DB のテーブルの一覧・詳細）へ移る（D-130-02）。WordPress 側の値は、WordPress の DB の画面へ移る（/database/ の中で移る。D-138）。
 * テーブルを足したときは、LABELS に日本語名を足す（ない名前はテーブル名だけで出す）。
 */
class DatabaseTables
{
    /**
     * テーブルの日本語名（取り込んだ WordPress のデータの11テーブルは WordPressRecordController の名前）
     */
    protected const LABELS = [
        'affiliate_programs'                  => 'アフィリエイトのプログラム',
        'ai_batch_items'                      => 'AIの一括処理の対象',
        'ai_batches'                          => 'AIの一括処理',
        'ai_credit_entries'                   => 'AIのクレジットの記録',
        'ai_generations'                      => 'AIの生成',
        'ai_price_changes'                    => 'AIの料金の変更',
        'ai_price_checks'                     => 'AIの料金の確認',
        'ai_prices'                           => 'AIの料金',
        'article_draft_histories'             => '編集案の変更履歴',
        'article_drafts'                      => '編集案',
        'article_evaluation_details'          => '品質評価の項目ごとの判定',
        'article_evaluations'                 => '品質評価',
        'article_keywords'                    => '記事のキーワード',
        'article_management_histories'        => '記事の管理情報の変更履歴',
        'article_management_suggestions'      => '記事の管理情報の提案',
        'article_managements'                 => '記事の管理情報',
        'article_material_reviews'            => '記事の素材の見直し',
        'article_materials'                   => '記事と素材のつながり',
        'article_media'                       => '記事が使うメディア',
        'article_relations'                   => '記事どうしの関係',
        'author_histories'                    => '投稿者の変更履歴',
        'backups'                             => 'バックアップ',
        'blog_ai_settings'                    => 'ブログごとのAIの設定',
        'blog_credentials'                    => 'ブログの認証情報',
        'blog_google_properties'              => 'ブログとGoogleのサービスのつながり',
        'blog_histories'                      => 'ブログの変更履歴',
        'blog_setting_histories'              => 'WordPressのサイト設定の変更履歴',
        'blog_settings'                       => 'WordPressのサイト設定',
        'blogs'                               => 'ブログ',
        'cache'                               => 'キャッシュ',
        'cache_locks'                         => 'キャッシュのロック',
        'category_eyecatches'                 => 'カテゴリのアイキャッチ',
        'category_histories'                  => 'カテゴリの変更履歴',
        'category_launch_children'            => 'カテゴリ立ち上げの子カテゴリ',
        'category_launches'                   => 'カテゴリ立ち上げ',
        'custom_content_histories'            => 'カスタム投稿タイプの内容の変更履歴',
        'custom_content_terms'                => 'カスタム投稿タイプの内容とカスタムタクソノミーの項目のつながり',
        'custom_term_histories'               => 'カスタムタクソノミーの項目の変更履歴',
        'database_usage_items'                => 'DBの使用量の内訳',
        'database_usage_measurements'         => 'DBの使用量の計算',
        'environment_checks'                  => 'サーバー環境の点検',
        'failed_jobs'                         => '失敗したキューの処理',
        'google_accounts'                     => 'Googleのアカウント',
        'google_adsense_dimension_daily'      => 'AdSenseの日ごとの内訳',
        'google_adsense_page_daily'           => 'AdSenseのページごとの日ごとの値',
        'google_adsense_site_daily'           => 'AdSenseのサイト全体の日ごとの値',
        'google_analytics_page_channel_daily' => 'アナリティクスのページ・チャネルごとの日ごとの値',
        'google_analytics_outbound_click_daily' => 'アナリティクスのページ・外部リンクごとの日ごとのクリック（アフィリエイトのリンクが押された回数）',
        'google_analytics_page_daily'         => 'アナリティクスのページごとの日ごとの値',
        'google_analytics_site_daily'         => 'アナリティクスのサイト全体の日ごとの値',
        'google_fetch_runs'                   => 'Googleのデータの取得の記録',
        'google_index_statuses'               => 'Googleのインデックスの状態',
        'google_search_console_page_daily'    => 'Search Consoleのページごとの日ごとの値',
        'google_search_console_query_daily'   => 'Search Consoleの検索語句ごとの日ごとの値',
        'google_search_console_site_daily'    => 'Search Consoleのサイト全体の日ごとの値',
        'images'                              => '画像',
        'internal_links'                      => '内部リンク',
        'job_batches'                         => 'キューの処理のまとまり',
        'jobs'                                => 'キューの処理待ち',
        'login_histories'                     => 'ログイン履歴',
        'material_categories'                 => '素材とカテゴリのつながり',
        'material_suggestions'                => '素材の提案',
        'materials'                           => '素材',
        'media_histories'                     => 'メディアの変更履歴',
        'migrations'                          => 'DBの変更（マイグレーション）の記録',
        'notices'                             => '通知',
        'page_histories'                      => '固定ページの変更履歴',
        'pagespeed_responses'                 => 'PageSpeed Insightsの応答',
        'pagespeed_runs'                      => 'PageSpeed Insightsの計測',
        'password_reset_tokens'               => 'パスワード再設定の受付',
        'post_categories'                     => '投稿とカテゴリのつながり',
        'post_histories'                      => '投稿の変更履歴',
        'post_tags'                           => '投稿とタグのつながり',
        'revision_findings'                   => '改修の指摘',
        'scheduled_task_runs'                 => '定期実行の記録',
        'scheduled_task_settings'             => '定期実行の設定',
        'sessions'                            => 'ログイン中のセッション',
        'status_histories'                    => '投稿ステータスの定義の変更履歴',
        'sync_issues'                         => '同期の問題',
        'sync_run_resources'                  => '同期の対象ごとの結果',
        'sync_runs'                           => 'WordPressとの同期の記録',
        'system_settings'                     => 'BlogOSの設定',
        'revenue_article_links'               => '収益記事へのリンクを集客記事に入れた記録',
        'tag_histories'                       => 'タグの変更履歴',
        'taxonomy_histories'                  => 'タクソノミーの定義の変更履歴',
        'topic_suggestions'                   => '記事の題材の提案',
        'type_histories'                      => '投稿タイプの定義の変更履歴',
        'users'                               => '利用者',
        'voice_turns'                         => '音声の会話の記録',
        'wordpress_components'                => 'WordPressのプラグイン・テーマ',
        'wordpress_push_operations'           => 'WordPressへの反映記録',
    ];

    /**
     * 値を出さない列（画面では「****（説明）」と出す。WordPress API情報の Authorization と同じ形）
     */
    protected const SECRETS = [
        'users'                 => ['password' => 'パスワードのハッシュを保存', 'remember_token' => 'ログインを保つための値を保存'],
        'blog_credentials'      => ['secret' => 'Application Password を暗号化して保存'],
        'google_accounts'       => ['access_token' => 'Google のアクセストークンを暗号化して保存', 'refresh_token' => 'Google のリフレッシュトークンを暗号化して保存'],
        'sessions'              => ['payload' => 'ログイン中の情報を保存'],
        'jobs'                  => ['payload' => '処理の内容を保存'],
        'failed_jobs'           => ['payload' => '処理の内容を保存'],
        'cache'                 => ['value' => 'キャッシュの値を保存'],
        'password_reset_tokens' => ['token' => 'パスワード再設定のための値を保存'],
    ];

    /**
     * 変更履歴のテーブルを持つテーブル（テーブル => [履歴のテーブル, 履歴の元を指す列]）。
     * 詳細に変更履歴パネルを出し、関連パネルには出さない。取り込んだ WordPress のデータの11テーブルも同じ（D-134-01）。
     * ログイン履歴（login_histories）は、変更の履歴ではないため含めない（利用者の詳細の関連パネルに出す）
     */
    protected const HISTORIES = [
        'article_drafts'      => ['article_draft_histories', 'article_draft_id'],
        'article_managements' => ['article_management_histories', 'article_management_id'],
        'blogs'               => ['blog_histories', 'blog_id'],
        'blog_settings'       => ['blog_setting_histories', 'blog_setting_id'],
        'posts'               => ['post_histories', 'post_id'],
        'pages'               => ['page_histories', 'page_id'],
        'media'               => ['media_histories', 'media_id'],
        'categories'          => ['category_histories', 'category_id'],
        'tags'                => ['tag_histories', 'tag_id'],
        'authors'             => ['author_histories', 'author_id'],
        'custom_contents'     => ['custom_content_histories', 'custom_content_id'],
        'custom_terms'        => ['custom_term_histories', 'custom_term_id'],
        'statuses'            => ['status_histories', 'status_id'],
        'types'               => ['type_histories', 'type_id'],
        'taxonomies'          => ['taxonomy_histories', 'taxonomy_id'],
    ];

    /**
     * blog_id を持つが、選択中のブログで絞らないテーブル（ブログの切り替え・登録のため、全てのブログの分を出す。利用者の判断）
     */
    protected const UNSCOPED = ['blog_ai_settings', 'blog_credentials', 'blog_google_properties', 'blog_histories', 'blog_settings', 'blog_setting_histories'];

    /**
     * 一覧に出す列を決めたテーブル（ほかの列は、詳細だけで出す。利用者の判断。D-147-03）
     */
    protected const LIST_COLUMNS = [
        'categories'         => ['id', 'name', 'slug', 'synced_at'],
        'category_histories' => ['id', 'category_id', 'source', 'field', 'changed_at'],
    ];

    /**
     * 一覧で、値の代わりに、つながる先の名前（リンク）を出す列（利用者の判断。D-148-02）
     */
    protected const LIST_NAMES = [
        'category_histories' => ['category_id'],
    ];

    /**
     * 一覧で、値の代わりに、日本語の名前（列の説明の「値：名前」。ValueLabels）を出す列（利用者の判断。D-148-02）
     */
    protected const LIST_VALUE_LABELS = [
        'category_histories' => ['source'],
    ];

    /**
     * 「条件」パネルで、つながる先の行を選ぶ欄で絞り込む列（テーブル => [列, 選ぶ先のテーブル, 子を持つ行だけか]。利用者の判断。D-148-03・D-148-04）。
     * 選ぶ先が同じテーブルなら、選んだ行と、その子・孫で絞る（branch。カテゴリ一覧の「親カテゴリ」と同じ）。違うテーブルなら、その列の値で絞る（column=value）。
     * 選択肢は、選ぶ先の行を親子の順に並べ、字下げと「└」を付けて「ID（名前）」で出す
     */
    protected const SELECT_FILTERS = [
        'categories'         => ['id', 'categories', true],
        'category_histories' => ['category_id', 'categories', false],
    ];

    /**
     * 一覧を親子の順（カテゴリ一覧と同じ）に並べるテーブル => 兄弟の並びに使う列（利用者の判断。D-147-02）
     */
    protected const TREE_ORDER = [
        'categories' => 'name',
    ];

    /**
     * リンクの文字に使う列（先にあるものを使う）
     */
    protected const TEXT_COLUMNS = ['display_name', 'name', 'title', 'title_raw', 'email', 'key', 'task_key', 'price_key', 'migration', 'slug'];

    /**
     * DB に外部キーの定義はないが、ほかのテーブルの行を指している列（D-130-01）。詳細の値の横に、外部キーと同じ「（名前 #ID）」でつながる先を出す。
     * テーブル => [列 => [つながる先のテーブル, つながる先の列（主キーでなくてもよい。1行に決まる列）, 値が一覧（JSON）か]]。
     * つながる先が blog_id を持つときは、元の行と同じブログの行を探す（slug・wordpress_id はブログごとに決まるため）
     */
    protected const LOGICAL_KEYS = [
        'posts'                  => ['status' => ['statuses', 'slug', false], 'type' => ['types', 'slug', false]],
        'pages'                  => ['status' => ['statuses', 'slug', false], 'type' => ['types', 'slug', false]],
        'media'                  => ['status' => ['statuses', 'slug', false]],
        'custom_contents'        => ['status' => ['statuses', 'slug', false], 'type' => ['types', 'slug', false]],
        'custom_terms'           => ['taxonomy' => ['taxonomies', 'slug', false]],
        'types'                  => ['taxonomies' => ['taxonomies', 'slug', true]],
        'taxonomies'             => ['types' => ['types', 'slug', true]],
        'topic_suggestions'      => ['material_ids' => ['materials', 'id', true], 'link_post_ids' => ['posts', 'id', true]],
        'blog_histories'         => ['sync_run_id' => ['sync_runs', 'id', false]],
        'blog_setting_histories' => ['sync_run_id' => ['sync_runs', 'id', false]],
        'sessions'               => ['user_id' => ['users', 'id', false]],
        'ai_price_changes'       => ['price_key' => ['ai_prices', 'price_key', false]],
        'ai_generations'         => ['model' => ['ai_prices', 'price_key', false]],
        'ai_batches'             => ['model' => ['ai_prices', 'price_key', false]],
    ];

    /**
     * WordPress 側の値（WordPress の ID）を持つ列（D-138-01）。詳細の値の横に、WordPress の DB のその行への「（名前 #ID）」のリンクを出す（WordPress の DB の画面。/database/ の中で移る）。
     * テーブル => [列 => WordPress の本体のテーブル（posts：投稿・固定ページ・メディアなど、users：ユーザー、terms：カテゴリ・タグなど）、
     * または「resource_type」（行の resource_type の値で決める）]。末尾が「[]」のものは、値が ID の一覧（JSON）。
     * WordPress の DB は、行の blog_id のブログの DB（WordPressDatabaseTables::schemaForBlog）。見えなければ、リンクを出さない。値が 0 のものは「なし」のため出さない
     */
    protected const WORDPRESS_KEYS = [
        'posts'                     => ['wordpress_id' => 'posts', 'wordpress_author_id' => 'users', 'wordpress_featured_media_id' => 'posts'],
        'pages'                     => ['wordpress_id' => 'posts', 'wordpress_author_id' => 'users', 'wordpress_featured_media_id' => 'posts', 'wordpress_parent_id' => 'posts'],
        'media'                     => ['wordpress_id' => 'posts', 'wordpress_author_id' => 'users', 'wordpress_post_id' => 'posts'],
        'custom_contents'           => ['wordpress_id' => 'posts', 'wordpress_author_id' => 'users', 'wordpress_featured_media_id' => 'posts', 'wordpress_parent_id' => 'posts'],
        'categories'                => ['wordpress_id' => 'terms', 'wordpress_parent_id' => 'terms'],
        'tags'                      => ['wordpress_id' => 'terms'],
        'custom_terms'              => ['wordpress_id' => 'terms', 'wordpress_parent_id' => 'terms'],
        'authors'                   => ['wordpress_id' => 'users'],
        'article_drafts'            => ['wordpress_category_ids' => 'terms[]', 'wordpress_tag_ids' => 'terms[]', 'wordpress_featured_media_id' => 'posts', 'wordpress_parent_id' => 'posts'],
        'article_media'             => ['wordpress_media_id' => 'posts'],
        'wordpress_push_operations' => ['wordpress_id' => 'resource_type'],
        'sync_issues'               => ['resource_key' => 'resource_type'],
    ];

    /**
     * resource_type の値から、WordPress の本体のテーブル（反映記録は post・category など、同期の問題は posts・categories など）
     */
    protected const WORDPRESS_RESOURCES = [
        'post' => 'posts', 'page' => 'posts', 'media' => 'posts', 'category' => 'terms', 'tag' => 'terms',
        'posts' => 'posts', 'pages' => 'posts', 'custom_contents' => 'posts', 'categories' => 'terms', 'tags' => 'terms', 'custom_terms' => 'terms', 'authors' => 'users',
    ];

    /** @var array<string, mixed> DB から読んだテーブルの構造を使い回す（構造は migrate のときだけ変わる） */
    protected static array $memo = [];

    /**
     * BlogOS の DB のテーブル名の一覧
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return self::$memo['names'] ??= Schema::getTableListing((string) DB::getDatabaseName(), false);
    }

    public static function exists(string $table): bool
    {
        return in_array($table, self::names(), true);
    }

    /**
     * 日本語名（なければ null）
     */
    public static function label(string $table): ?string
    {
        return WordPressRecordController::definitions()[$table]['label'] ?? self::LABELS[$table] ?? null;
    }

    /**
     * 取り込んだ WordPress のデータの11テーブルか（一覧・詳細は、その画面を使う）
     */
    public static function isWordPress(string $table): bool
    {
        return isset(WordPressRecordController::definitions()[$table]);
    }

    /**
     * 列の一覧（name・type_name など。Schema::getColumns の形）
     *
     * @return list<array<string, mixed>>
     */
    public static function columns(string $table): array
    {
        return self::$memo['columns'][$table] ??= Schema::getColumns($table);
    }

    public static function hasColumn(string $table, string $column): bool
    {
        return in_array($column, array_column(self::columns($table), 'name'), true);
    }

    /**
     * 主キーの列（1列でなければ null。詳細へのリンクを出さない）
     */
    public static function primaryKey(string $table): ?string
    {
        if (! array_key_exists($table, self::$memo['primary'] ?? [])) {
            $columns = collect(Schema::getIndexes($table))->firstWhere('primary', true)['columns'] ?? [];
            self::$memo['primary'][$table] = count($columns) === 1 ? $columns[0] : null;
        }

        return self::$memo['primary'][$table];
    }

    /**
     * 一覧に出す列（長い文章・JSON の列は、詳細だけで出す）
     *
     * @return list<string>
     */
    public static function listColumns(string $table): array
    {
        // 列を決めたテーブルは、その列だけ（D-147-03）
        $columns = self::LIST_COLUMNS[$table] ?? collect(self::columns($table))
            ->reject(fn ($column) => preg_match('/text|json|blob/i', (string) $column['type_name']))
            ->pluck('name')->values()->all();

        // 並びは、一覧表の列の共通のルール（左端に ID・名前、右端に作成日・更新日・同期日。D-139-01）
        return ListColumns::order($columns, self::primaryKey($table));
    }

    /**
     * 一覧を親子の順に並べるテーブル（テーブル => 兄弟の並びに使う列）。カテゴリ一覧（/categories）と同じ並び（D-147-02）
     */
    public static function treeOrderColumn(string $table): ?string
    {
        return self::TREE_ORDER[$table] ?? null;
    }

    /**
     * 行を親子の順に並べる（親 → 子・孫）。兄弟は、渡した行の順のまま（DB で treeOrderColumn の順に読んで渡す。カテゴリ一覧と同じ並び）。
     * 親が行の中にない行は、上の階層として扱う。各行の深さは、主キー => 深さ で返す（D-147-02）
     *
     * @param  iterable<object>  $rows
     * @return array{0: list<object>, 1: array<int|string, int>}
     */
    public static function treeOrder(string $table, iterable $rows): array
    {
        $key = self::primaryKey($table);
        $parent = self::treeColumn($table);
        $rows = collect($rows)->values();
        $ids = $rows->pluck($key)->map(fn ($id) => (string) $id)->flip();
        $children = $rows->groupBy(fn ($row) => $row->{$parent} !== null && $ids->has((string) $row->{$parent}) ? (string) $row->{$parent} : '');

        $ordered = [];
        $depths = [];
        $walk = function (string $parentId, int $depth) use (&$walk, &$ordered, &$depths, $children, $key): void {
            foreach ($children->get($parentId, collect()) as $row) {
                if (isset($depths[$row->{$key}])) {
                    continue;
                }
                $depths[$row->{$key}] = $depth;
                $ordered[] = $row;
                $walk((string) $row->{$key}, $depth + 1);
            }
        };
        $walk('', 0);
        // 親子が輪になっていて、どこからもたどれない行は、最後に
        foreach ($rows as $row) {
            if (! isset($depths[$row->{$key}])) {
                $depths[$row->{$key}] = 0;
                $ordered[] = $row;
            }
        }

        return [$ordered, $depths];
    }

    /**
     * 絞り込みの対象の列（文字の列。秘密の値の列は除く）
     *
     * @return list<string>
     */
    public static function searchColumns(string $table): array
    {
        return collect(self::columns($table))
            ->filter(fn ($column) => in_array(strtolower((string) $column['type_name']), ['varchar', 'char'], true))
            ->pluck('name')
            ->reject(fn ($column) => self::secret($table, $column) !== null)
            ->values()->all();
    }

    /**
     * 外部キーの列（列 => つながる先のテーブル。1列で、つながる先の主キーを指すものだけ）
     *
     * @return array<string, string>
     */
    public static function foreignKeys(string $table): array
    {
        return self::$memo['foreign'][$table] ??= collect(Schema::getForeignKeys($table))
            ->filter(fn ($key) => count($key['columns']) === 1)
            ->mapWithKeys(fn ($key) => [$key['columns'][0] => $key['foreign_table']])
            ->all();
    }

    /**
     * 親子をたどる列：同じテーブルの行を外部キーで指す列（例：categories の parent_id）。なければ null。
     * 一覧の「指定した行と、その子・孫」の絞り込み（branch）に使う（D-146-01）
     */
    public static function treeColumn(string $table): ?string
    {
        return collect(self::foreignKeys($table))->search($table) ?: null;
    }

    /**
     * 指定した行と、その子・孫の主キー（treeColumn でたどる。輪になっているときは止める。D-146-01）
     *
     * @return list<int|string>
     */
    public static function branchIds(string $table, mixed $rootId): array
    {
        $column = self::treeColumn($table);
        $key = self::primaryKey($table);
        if ($column === null || $key === null || ! DB::table($table)->where($key, $rootId)->exists()) {
            return [];
        }

        $ids = [$rootId];
        $frontier = [$rootId];
        while ($frontier !== []) {
            $children = DB::table($table)->whereIn($column, $frontier)->pluck($key)->reject(fn ($id) => in_array($id, $ids, false))->values()->all();
            array_push($ids, ...$children);
            $frontier = $children;
        }

        return $ids;
    }

    /**
     * このテーブルを外部キーで指しているテーブルと列（関連のパネル。D-80）
     *
     * @return list<array{table: string, column: string}>
     */
    public static function referencedBy(string $table): array
    {
        return collect(DB::select(
            'select TABLE_NAME as table_name, COLUMN_NAME as column_name from information_schema.KEY_COLUMN_USAGE where TABLE_SCHEMA = ? and REFERENCED_TABLE_NAME = ? order by TABLE_NAME, COLUMN_NAME',
            [(string) DB::getDatabaseName(), $table],
        ))->map(fn ($row) => ['table' => $row->table_name, 'column' => $row->column_name])->all();
    }

    /**
     * 選択中のブログで絞るか（blog_id があるテーブル。ブログの情報のテーブルは絞らない）
     */
    public static function scopedByBlog(string $table): bool
    {
        return self::hasColumn($table, 'blog_id') && ! in_array($table, self::UNSCOPED, true);
    }

    /**
     * 変更履歴のテーブル（[履歴のテーブル, 履歴の元を指す列]。なければ null）
     *
     * @return array{0: string, 1: string}|null
     */
    public static function history(string $table): ?array
    {
        return self::HISTORIES[$table] ?? null;
    }

    /**
     * 値を出さない列なら、その説明（なければ null）
     */
    public static function secret(string $table, string $column): ?string
    {
        return self::SECRETS[$table][$column] ?? null;
    }

    /**
     * 画面に出す値（秘密の値は「****（説明）」、_at・_gmt の日時は日本時間。D-72-04）
     */
    public static function display(string $table, string $column, mixed $value): mixed
    {
        if (($secret = self::secret($table, $column)) !== null) {
            return $value === null || $value === '' ? $value : "****（{$secret}）";
        }

        return DisplayTime::value($column, $value);
    }

    /**
     * 一覧の画面の URL（BlogOS の DB のテーブルの一覧）。
     * 取り込んだ WordPress のデータの11テーブルも、こちらの画面にする：BlogOS の DB のテーブルの画面のパネルの中のリンクは、
     * BlogOS の DB のテーブルの画面の中で移る（取り込んだWordPressのデータの画面へは移らない。D-130-02。WordPress 側の値は WordPress の DB の画面へ。D-138-01）
     */
    public static function listUrl(string $table, array $query = []): string
    {
        return route('database.blogos-db.index', ['table' => $table] + $query);
    }

    /**
     * レコードの詳細の画面の URL（BlogOS の DB のテーブルの詳細。11テーブルも同じ。D-130-02）
     */
    public static function recordUrl(string $table, mixed $id): string
    {
        return route('database.blogos-db.show', ['table' => $table, 'id' => $id]);
    }

    /**
     * つながる先のレコードのリンク（{text, url}。値が空なら null。レコードがなければ、リンクにせず「（記録にない）」と出す）
     *
     * @return array{text: string, url: string|null}|null
     */
    public static function link(string $table, mixed $id): ?array
    {
        if ($id === null || $id === '' || ! self::exists($table) || ($key = self::primaryKey($table)) === null) {
            return null;
        }

        $row = DB::table($table)->where($key, $id)->first();
        if ($row === null) {
            return ['text' => "{$id}（記録にない）", 'url' => null];
        }

        return self::rowLink($table, $row);
    }

    /**
     * 行のリンク（「名前 #主キー」。名前などの列がなければ「テーブルの日本語名 #主キー」）
     *
     * @return array{text: string, url: string}
     */
    protected static function rowLink(string $table, object $row): array
    {
        $id = $row->{self::primaryKey($table)};

        return ['text' => self::rowName($table, $row) . " #{$id}", 'url' => self::recordUrl($table, $id)];
    }

    /**
     * 行の名前に使う列（TEXT_COLUMNS のうち、テーブルにある最初の列。なければ null）。一覧の表示項目の設定の「名前の項目」（D-153-04）
     */
    public static function nameColumn(string $table): ?string
    {
        foreach (self::TEXT_COLUMNS as $column) {
            if (self::hasColumn($table, $column)) {
                return $column;
            }
        }

        return null;
    }

    /**
     * 外部キーの定義のない、ほかのテーブルの行を指している列（列 => [つながる先のテーブル, つながる先の列, 値が一覧か]。D-130-01）
     *
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function logicalKeys(string $table): array
    {
        return self::LOGICAL_KEYS[$table] ?? [];
    }

    /**
     * 列の値が、テーブルの中で1つの行だけに決まるか（その列だけ、または blog_id と組の一意のインデックスがある。主キーも含む）
     */
    public static function unique(string $table, string $column): bool
    {
        return self::$memo['unique'][$table][$column] ??= collect(Schema::getIndexes($table))
            ->contains(fn ($index) => ($index['unique'] || $index['primary']) && in_array($column, $index['columns'], true)
                && array_diff($index['columns'], [$column, 'blog_id']) === []);
    }

    /**
     * 行の名前（TEXT_COLUMNS の先にある列。なければテーブルの日本語名）
     */
    protected static function rowName(string $table, object $row): string
    {
        $text = collect(self::TEXT_COLUMNS)->map(fn ($column) => $row->{$column} ?? null)->first(fn ($value) => $value !== null && $value !== '');

        return $text !== null ? \Illuminate\Support\Str::limit((string) $text, 60) : (self::label($table) ?? $table);
    }

    /**
     * 「絞り込み条件」の値の形：「ID（名前）」（選択中のブログの「1（ブログの名前）」と同じ形。D-148-05）。行がなければ ID だけ
     */
    public static function idWithName(string $table, mixed $id): string
    {
        $key = self::primaryKey($table);
        $row = $key !== null && self::exists($table) ? DB::table($table)->where($key, $id)->first() : null;

        return $row !== null ? "{$id}（" . self::rowName($table, $row) . '）' : (string) $id;
    }

    /**
     * 一覧で名前を出す列の、値 => つながる先の {text: 名前, url: 詳細}（列 => 値 => …。表示する行の分だけ、まとめて読む。D-148-02）
     *
     * @param  iterable<object>  $rows
     * @return array<string, array<string, array{text: string, url: string}>>
     */
    public static function listNames(string $table, iterable $rows): array
    {
        $names = [];
        foreach (self::LIST_NAMES[$table] ?? [] as $column) {
            $target = self::foreignKeys($table)[$column] ?? null;
            $key = $target !== null ? self::primaryKey($target) : null;
            if ($key === null) {
                continue;
            }
            $values = collect($rows)->pluck($column)->filter(fn ($value) => $value !== null && $value !== '')->unique()->values()->all();
            $names[$column] = DB::table($target)->whereIn($key, $values)->get()
                ->mapWithKeys(fn ($row) => [(string) $row->{$key} => ['text' => self::rowName($target, $row), 'url' => self::recordUrl($target, $row->{$key})]])
                ->all();
        }

        return $names;
    }

    /**
     * 一覧で日本語の名前を出す列の、値 => 名前（列 => 値 => 名前。D-148-02）
     *
     * @return array<string, array<string, string>>
     */
    public static function listValueLabels(string $table): array
    {
        return collect(self::LIST_VALUE_LABELS[$table] ?? [])
            ->mapWithKeys(fn ($column) => [$column => ValueLabels::parse(DatabaseColumns::describe($table, $column))])
            ->all();
    }

    /**
     * 「条件」パネルの、つながる先の行を選ぶ欄（なければ null。D-148-03・D-148-04）。
     * column：項目名（絞り込む列）、branch：選んだ行と子・孫で絞るか（同じテーブル）、options：親子の順の [value, text, depth]。
     * 選択肢は、選ぶ先のテーブルが blog_id を持つなら、選択中のブログと、どのブログにも属さない行（一覧と同じ）
     *
     * @return array{column: string, branch: bool, options: list<array{value: string, text: string, depth: int}>}|null
     */
    public static function selectFilter(string $table, ?int $blogId): ?array
    {
        if (! isset(self::SELECT_FILTERS[$table])) {
            return null;
        }
        [$column, $target, $parentsOnly] = self::SELECT_FILTERS[$table];
        $key = self::primaryKey($target);
        $parent = self::treeColumn($target);
        $order = self::treeOrderColumn($target);
        $rows = DB::table($target)
            ->when(self::scopedByBlog($target), fn ($query) => $query->where(fn ($query) => $query->whereNull('blog_id')->when($blogId, fn ($query) => $query->orWhere('blog_id', $blogId))))
            ->when($order !== null, fn ($query) => $query->orderBy($order))
            ->orderBy($key)
            ->get();
        [$ordered, $depths] = $parent !== null ? self::treeOrder($target, $rows) : [$rows->all(), []];
        $parentIds = $parent !== null ? $rows->pluck($parent)->filter()->map(fn ($id) => (string) $id)->flip() : collect();

        $options = [];
        foreach ($ordered as $row) {
            if ($parentsOnly && ! $parentIds->has((string) $row->{$key})) {
                continue;
            }
            $options[] = ['value' => (string) $row->{$key}, 'text' => $row->{$key} . '（' . self::rowName($target, $row) . '）', 'depth' => $depths[$row->{$key}] ?? 0];
        }

        return ['column' => $column, 'branch' => $target === $table, 'options' => $options];
    }

    /**
     * ほかのテーブルの行を指している列（列 => つながる先のテーブル）：外部キーと、外部キーの定義のない列（LOGICAL_KEYS。D-130-01）と、
     * WordPress 側の値の列（WORDPRESS_KEYS。つながる先は「wordpress:本体のテーブル」。D-138-01）
     *
     * @return array<string, string>
     */
    public static function relationColumns(string $table): array
    {
        return self::foreignKeys($table)
            + array_map(fn ($key) => $key[0], self::LOGICAL_KEYS[$table] ?? [])
            + array_map(fn ($core) => 'wordpress:' . rtrim($core, '[]'), self::WORDPRESS_KEYS[$table] ?? []);
    }

    /**
     * WordPress 側の値の、WordPress の DB のその行へのリンク（D-138-01）。「名前 #ID」（行がなければ「ID（記録にない）」）。
     * WordPress の DB が見えない・値が空や 0 のときは []（値だけを出す）
     *
     * @return list<array{text: string, url: string|null}>
     */
    protected static function wordpressLinks(string $table, string $column, mixed $value, array $row): array
    {
        $core = self::WORDPRESS_KEYS[$table][$column];
        if ($core === 'resource_type') {
            $core = self::WORDPRESS_RESOURCES[(string) ($row['resource_type'] ?? '')] ?? null;
        }
        if ($core === null || ! isset($row['blog_id'])) {
            return [];
        }
        $many = str_ends_with($core, '[]');
        $core = rtrim($core, '[]');
        $values = $many ? (array) (json_decode((string) $value, true) ?? []) : [$value];
        $values = array_values(array_filter($values, fn ($item) => is_scalar($item) && preg_match('/^[1-9][0-9]*$/', (string) $item)));
        if ($values === []) {
            return [];
        }

        $wordpress = app(WordPressDatabaseTables::class);
        if (($schema = $wordpress->schemaForBlog((int) $row['blog_id'])) === null) {
            return [];
        }
        $wpTable = $wordpress->tableName($schema, $core);
        if (! $wordpress->exists($schema, $wpTable)) {
            return [];
        }

        return array_values(array_filter(array_map(fn ($item) => $wordpress->link($schema, $wpTable, $item), $values)));
    }

    /**
     * 列の値の、つながる先のリンク（詳細の値の横に「（名前 #ID）」で出す。値が空・空の一覧なら []。行がなければ「値（記録にない）」）。
     * 外部キーの列も、外部キーの定義のない列（LOGICAL_KEYS）も、同じ形で出す（D-80-04・D-130-01）。
     * $row は、値を持つ行（つながる先をブログで絞るときの blog_id を読む）
     *
     * @return list<array{text: string, url: string|null}>
     */
    public static function linksFor(string $table, string $column, mixed $value, array $row = []): array
    {
        if (isset(self::foreignKeys($table)[$column])) {
            return array_values(array_filter([self::link(self::foreignKeys($table)[$column], $value)]));
        }
        if (isset(self::WORDPRESS_KEYS[$table][$column])) {
            return self::wordpressLinks($table, $column, $value, $row);
        }
        if (! isset(self::LOGICAL_KEYS[$table][$column])) {
            return [];
        }

        [$target, $key, $many] = self::LOGICAL_KEYS[$table][$column];
        $values = $many ? (array) (json_decode((string) $value, true) ?? []) : [$value];
        $values = array_values(array_filter($values, fn ($item) => $item !== null && $item !== '' && ! is_array($item)));
        if ($values === [] || ! self::exists($target)) {
            return [];
        }

        $found = DB::table($target)
            ->when(self::hasColumn($target, 'blog_id') && isset($row['blog_id']), fn ($query) => $query->where('blog_id', $row['blog_id']))
            ->whereIn($key, $values)
            ->get()
            ->keyBy(fn ($found) => (string) $found->{$key});

        return array_map(fn ($item) => ($found->has((string) $item))
            ? self::rowLink($target, $found->get((string) $item))
            : ['text' => "{$item}（記録にない）", 'url' => null], $values);
    }
}
