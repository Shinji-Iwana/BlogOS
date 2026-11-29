<?php

namespace Tests\Unit;

use App\Support\ListColumns;
use PHPUnit\Framework\TestCase;

/**
 * 一覧表の列の並びの共通のルール（D-139-01）：左端に「ID」「名前」、右端に「作成日」「更新日」「同期日」の順。間の列は今の順のまま
 */
class ListColumnsTest extends TestCase
{
    public function test_id_and_name_go_left_and_dates_go_right(): void
    {
        // BlogOS の DB の投稿のような並び（日時が途中にある）
        $this->assertSame(
            ['id', 'title_raw', 'blog_id', 'wordpress_id', 'wordpress_deleted_at', 'slug', 'status', 'created_at', 'updated_at', 'wordpress_modified', 'wordpress_modified_gmt', 'synced_at'],
            ListColumns::order(['id', 'blog_id', 'wordpress_id', 'wordpress_modified', 'wordpress_modified_gmt', 'synced_at', 'wordpress_deleted_at', 'created_at', 'updated_at', 'title_raw', 'slug', 'status'], 'id'),
        );
        // 名前は最初の1つだけを寄せる。ID は主キーの列（id という名前でなくてもよい）
        $this->assertSame(
            ['film_id', 'title', 'description', 'name', 'last_update'],
            ListColumns::order(['film_id', 'last_update', 'description', 'title', 'name'], 'film_id'),
        );
        // 画面の見出し（日本語）も同じ意味なら同じに扱う
        $this->assertSame(['ID', '名前・タイトル', 'type', 'url'], ListColumns::order(['ID', 'type', '名前・タイトル', 'url']));
        $this->assertSame(['ブログ', '項目', '変更日時'], ListColumns::order(['変更日時', 'ブログ', '項目']));
        // 当てはまる列がなければ、今の順のまま
        $this->assertSame(['a', 'b', 'c'], ListColumns::order(['a', 'b', 'c']));
    }
}
