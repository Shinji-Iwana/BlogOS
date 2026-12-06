<?php

namespace App\Models;

use App\Enums\SuggestionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 記事の企画の案（D-40）。記事の案（type=article）と、子カテゴリの案（type=category）。
 */
class TopicSuggestion extends Model
{
    protected $guarded = ['id'];

    public const PRIORITIES = ['high' => '高', 'medium' => '中', 'low' => '低'];

    protected function casts(): array
    {
        return [
            'status'       => SuggestionStatus::class,
            'sub_keywords' => 'array',
            'sources'      => 'array',
            // 収益記事の案：比べる教材・収益記事へのリンクを置く集客記事（D-83-04）
            'material_ids'  => 'array',
            'link_post_ids' => 'array',
            'reviewed_at'  => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * 登録・見送りにした人
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function generation(): BelongsTo
    {
        return $this->belongsTo(AiGeneration::class, 'ai_generation_id');
    }

    /**
     * この案から作った記事の編集案（「この案で新規記事を作る」）
     */
    public function articleDraft(): BelongsTo
    {
        return $this->belongsTo(ArticleDraft::class, 'article_draft_id');
    }
}
