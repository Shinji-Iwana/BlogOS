<?php

namespace Tests\Feature;

use App\Support\WordPressColumns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 取り込んだ WordPress のデータのテーブル：全ての列に、何を保持する列かの説明がある（D-72-08。BlogOS の DB の画面の「?」に出す。取り込んだWordPressのデータの画面はなくした。D-154-01）
 */
class WordPressColumnsTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_column_has_a_description(): void
    {
        $missing = [];
        foreach (['posts', 'pages', 'media', 'categories', 'tags', 'authors', 'custom_contents', 'custom_terms', 'statuses', 'types', 'taxonomies'] as $table) {
            foreach (Schema::getColumnListing($table) as $column) {
                if (WordPressColumns::describe($table, $column) === null) {
                    $missing[] = "{$table}.{$column}";
                }
            }
        }

        $this->assertSame([], $missing, '説明のない列があります。App\Support\WordPressColumns に足してください。');
    }

    public function test_every_history_column_has_a_description(): void
    {
        $models = [\App\Models\Post::class, \App\Models\Page::class, \App\Models\Media::class, \App\Models\Category::class, \App\Models\Tag::class, \App\Models\Author::class,
            \App\Models\CustomContent::class, \App\Models\CustomTerm::class, \App\Models\Status::class, \App\Models\Type::class, \App\Models\Taxonomy::class];
        $missing = [];
        foreach ($models as $model) {
            $historyTable = (new ($model::historyClass()))->getTable();
            foreach (Schema::getColumnListing($historyTable) as $column) {
                if (WordPressColumns::describeHistory($column, $model::historyForeignKey()) === null) {
                    $missing[] = "{$historyTable}.{$column}";
                }
            }
        }

        $this->assertSame([], $missing, '説明のない履歴の列があります。App\Support\WordPressColumns の HISTORY に足してください。');
    }
}
