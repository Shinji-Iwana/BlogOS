<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * D-157：カテゴリの立ち上げ（D-41）と、子カテゴリの案に付けていた最初の記事の案をなくす。
     * 子カテゴリは、子カテゴリ案一覧の「企画」→ 子カテゴリ案詳細の「登録」で WordPress に作り、記事の案は、WordPress にある子カテゴリに対して出す。
     *
     * 1. データ（D-157-01）
     *    ・子カテゴリの案に付いている確認待ちの記事の案（parent_suggestion_id がある）は、見送りにする（列をなくすため）。
     *    ・「登録」（D-152。2026-12-01）より前の「採用」で、採用にした子カテゴリの案は、確認待ちに戻す（その案のカテゴリは作られていない。
     *      今は「登録」でカテゴリを作ったときだけ採用になる）。確認した人・日時も空に戻す。
     * 2. 列とテーブル（D-157-02）：
     *    topic_suggestions の parent_suggestion_id（子カテゴリの案の最初の記事の案）・launch_child_id・article_generation_id（立ち上げ）、
     *    article_drafts の category_launch_child_id・wordpress_parent_id（立ち上げ）、category_launch_children・category_launches。
     *    topic_suggestions の article_draft_id は、「この案で新規記事を作る」で作った編集案を結ぶため残す。
     */
    public function up(): void
    {
        DB::table('topic_suggestions')->where('type', 'article')->whereNotNull('parent_suggestion_id')->where('status', 'pending')
            ->update(['status' => 'rejected', 'reviewed_by' => null, 'reviewed_at' => now(), 'updated_at' => now()]);
        DB::table('topic_suggestions')->where('type', 'category')->where('status', 'accepted')->where('reviewed_at', '<', '2026-12-01 00:00:00')
            ->update(['status' => 'pending', 'reviewed_by' => null, 'reviewed_at' => null, 'updated_at' => now()]);

        Schema::table('topic_suggestions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('article_generation_id');
            $table->dropConstrainedForeignId('launch_child_id');
            $table->dropConstrainedForeignId('parent_suggestion_id');
        });
        Schema::table('article_drafts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_launch_child_id');
            $table->dropColumn('wordpress_parent_id');
        });
        Schema::dropIfExists('category_launch_children');
        Schema::dropIfExists('category_launches');
    }

    /**
     * Reverse the migrations.
     *
     * 列とテーブルの形だけを戻す（見送りにした記事の案・確認待ちに戻した子カテゴリの案、消した列の値は戻さない）
     */
    public function down(): void
    {
        Schema::create('category_launches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_id')->constrained('blogs')->cascadeOnDelete();
            $table->foreignId('parent_category_id')->constrained('categories')->cascadeOnDelete();
            $table->foreignId('parent_roadmap_draft_id')->nullable()->constrained('article_drafts')->nullOnDelete();
            $table->string('status', 20);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('category_launch_children', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_launch_id')->constrained('category_launches')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('topic_suggestion_id')->nullable()->constrained('topic_suggestions')->nullOnDelete();
            $table->string('name', 255);
            $table->string('slug', 100)->nullable();
            $table->text('scope')->nullable();
            $table->foreignId('roadmap_draft_id')->nullable()->constrained('article_drafts')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('article_drafts', function (Blueprint $table) {
            $table->unsignedBigInteger('wordpress_parent_id')->nullable()->after('wordpress_featured_media_id');
            $table->foreignId('category_launch_child_id')->nullable()->after('auto_reason')->constrained('category_launch_children')->nullOnDelete();
        });
        Schema::table('topic_suggestions', function (Blueprint $table) {
            $table->foreignId('parent_suggestion_id')->nullable()->after('category_id')->constrained('topic_suggestions')->cascadeOnDelete();
            $table->foreignId('launch_child_id')->nullable()->after('parent_suggestion_id')->constrained('category_launch_children')->nullOnDelete();
            $table->foreignId('article_generation_id')->nullable()->after('article_draft_id')->constrained('ai_generations')->nullOnDelete();
        });
    }
};
