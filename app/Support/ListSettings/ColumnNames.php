<?php

namespace App\Support\ListSettings;

use App\Support\DatabaseColumns;
use App\Support\DatabaseTables;

/**
 * BlogOS の DB の列の日本語名（一覧の表示項目のポップアップの「日本語名」と、表示ラベルを空にしたときの見出し。D-153-03）。
 *
 * 次の順に決める：
 *   1. テーブルごとの名前（TABLES）
 *   2. どのテーブルにも共通の名前（COMMON）
 *   3. 列の説明（DatabaseColumns。「?」に出す文）の最初の部分（「（」「。」「：」の前まで）
 *   4. ほかのテーブルを指す列なら、そのテーブルの日本語名
 *   5. 列の名前
 * 説明の最初の部分が名前に向かない形（「どの〜か」「BlogOS の中での〜」）なら、3 は使わない。
 */
final class ColumnNames
{
    /**
     * どのテーブルにも共通の名前（説明の最初の部分が、名前に向かない列）
     */
    protected const COMMON = [
        'id'                          => 'ID',
        'blog_id'                     => 'ブログ',
        'created_at'                  => '作成日時',
        'updated_at'                  => '更新日時',
        'synced_at'                   => '同期日時',
        'wordpress_deleted_at'        => 'WordPress で削除された日時',
        'wordpress_id'                => 'WordPress の ID',
        'changed_at'                  => '変わった日時',
        'change_set_id'               => '変更のまとまり',
        'sync_run_id'                 => '同期',
        'wordpress_push_operation_id' => 'WordPress への反映',
        'field'                       => '変わった項目',
        'old_value'                   => '変わる前の値',
        'new_value'                   => '変わった後の値',
        'name'                        => '名前',
        'slug'                        => 'スラッグ',
        'status'                      => '状態',
        'type'                        => '種類',
        'date'                        => '日付',
        'post_id'                     => '投稿',
        'page_id'                     => '固定ページ',
        'category_id'                 => 'カテゴリ',
        'tag_id'                      => 'タグ',
        'media_id'                    => 'メディア',
        'author_id'                   => '投稿者',
        'material_id'                 => '教材',
        'article_draft_id'            => '編集案',
        'ai_generation_id'            => 'AI の生成',
        'ai_batch_id'                 => 'まとめて実行',
        'image_id'                    => '画像',
        'parent_id'                   => '親',
        'link'                        => 'リンク',
        'url'                         => 'URL',
        'title'                       => 'タイトル',
        'title_raw'                   => 'タイトル',
        'title_rendered'              => 'タイトル（表示用）',
        'description'                 => '説明',
        'message'                     => 'メッセージ',
        'error'                       => 'エラー',
        'error_status'                => 'エラーの HTTP ステータス',
        'error_body'                  => 'エラーの応答の本文',
        'trigger'                     => 'きっかけ',
        'key'                         => 'キー',
        'value'                       => '値',
        'email'                       => 'メールアドレス',
        'model'                       => 'モデル',
        'memo'                        => 'メモ',
        'note'                        => 'メモ',
        'started_at'                  => '開始日時',
        'finished_at'                 => '終了日時',
        'completed_at'                => '完了日時',
        'fetched_at'                  => '取り込んだ日時',
        'checked_at'                  => '確かめた日時',
        'occurred_at'                 => '日時',
        'requested_by'                => '実行した人',
        'triggered_by'                => '実行した人',
        'created_by'                  => '作った人',
        'updated_by'                  => '最後に変えた人',
        'reviewed_by'                 => '確認した人',
        'reviewed_at'                 => '確認した日時',
        'user_id'                     => '利用者',
        'uuid'                        => 'UUID',
        'payload'                     => '内容',
        'source'                      => '元',
    ];

    /**
     * テーブルごとの名前（共通の名前より先に使う）
     */
    protected const TABLES = [
        'categories' => [
            'parent_id'           => '親カテゴリ',
            'wordpress_parent_id' => 'WordPress の親カテゴリの ID',
            'link'                => 'カテゴリのページの URL',
        ],
    ];

    public static function name(string $table, string $column): string
    {
        if (isset(self::TABLES[$table][$column])) {
            return self::TABLES[$table][$column];
        }
        if (isset(self::COMMON[$column])) {
            return self::COMMON[$column];
        }
        if (($derived = self::derive(DatabaseColumns::describe($table, $column))) !== null) {
            return $derived;
        }
        $target = DatabaseTables::relationColumns($table)[$column] ?? null;
        if ($target !== null && ! str_starts_with($target, 'wordpress:') && ($label = DatabaseTables::label($target)) !== null) {
            return $label;
        }

        return $column;
    }

    /**
     * 説明の最初の部分（「（」「。」「：」の前まで）。名前に向かない形なら null
     */
    public static function derive(?string $description): ?string
    {
        if ($description === null || $description === '') {
            return null;
        }
        $text = trim(preg_split('/[（。：]/u', $description)[0] ?? '');
        if ($text === '' || str_starts_with($text, 'どの') || str_contains($text, 'BlogOS の中での') || mb_strlen($text) > 30) {
            return null;
        }

        return $text;
    }
}
