<?php

namespace App\Support\ListSettings\Definitions;

use App\Models\AffiliateProgram;
use App\Support\ListSettings\ListTable;
use Illuminate\Database\Query\Builder;

/**
 * アフィリエイト提携先詳細（/materials/programs/{id}）の「記事（投稿）」「記事（固定ページ）」パネルの一覧（D-160-03）。
 *
 * 行：本文にこのプログラムのリンクがある記事（AffiliateProgramService::usage。WordPress 側で削除されたものは除く）。
 * 本文のリンクを読んで決める集まりのため、コントローラーが記事の ID を渡す（forProgram）。一覧は1つのテーブルだけを扱うため、投稿と固定ページで2つに分ける。
 * 一覧パネルと同じ部品で、「検索条件」の表（アフィリエイト提携先：名前）・全○件・15行を超える分のスクロール・ページ送り・設定（歯車）・DB のアイコンを出す。
 * DB のアイコンは、BlogOS の DB の投稿・固定ページの一覧を、この記事の ID の集まりを条件にして開く（carriedFilters。ListTable::idSetFilter）。
 * 条件パネル・変更履歴パネルは出さない（詳細の画面の中のパネルのため。カテゴリ詳細の関連記事と同じ。D-154-02）。
 * 中身（項目・リンク）は投稿一覧・固定ページ一覧（ArticleList）と同じ。並べ替えていないときは、公開日の新しい順（見出しに ↓）。
 */
abstract class ProgramArticleList extends ArticleList
{
    /** 詳細を開いているプログラム（表示項目のポップアップの「更新」では使わない） */
    protected ?AffiliateProgram $program = null;

    /** @var list<int> 行にする記事の ID */
    protected array $ids = [];

    /**
     * @param  list<int>  $ids  本文にこのプログラムのリンクがある記事の ID
     */
    public function forProgram(AffiliateProgram $program, array $ids): static
    {
        $this->program = $program;
        $this->ids = array_values(array_map('intval', $ids));

        return $this;
    }

    public function key(): string
    {
        return 'program-' . $this->type();
    }

    /**
     * 表示項目のポップアップの題名は「画面名＋パネル名＋表示項目」（例：アフィリエイト提携先詳細記事（投稿）表示項目）
     */
    public function title(): string
    {
        return 'アフィリエイト提携先詳細' . $this->panelTitle();
    }

    /**
     * パネルの題名（記事（投稿）・記事（固定ページ））
     */
    public function panelTitle(): string
    {
        return '記事（' . ($this->type() === 'posts' ? '投稿' : '固定ページ') . '）';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.title_raw', 'label' => 'タイトル'],
            ['key' => 'base.status', 'label' => 'ステータス'],
            ['key' => $this->management() . '.article_type', 'label' => '記事種類'],
            ['key' => 'base.wordpress_date_gmt', 'label' => '公開日'],
        ];
    }

    /**
     * 条件パネルは出さない（行は、いつもこのプログラムのリンクがある記事）
     */
    public function filterable(): bool
    {
        return false;
    }

    public function history(): ?array
    {
        return null;
    }

    public function presetFilters(): array
    {
        return [];
    }

    public function scope(Builder $query, string $alias): void
    {
        parent::scope($query, $alias);
        $this->ids !== [] ? $query->whereIn("{$alias}.id", $this->ids) : $query->whereRaw('1 = 0');
    }

    /**
     * DB のアイコン：この記事の ID の集まりを、開く先の ID の条件にする
     */
    public function carriedFilters(): array
    {
        return ['base.id' => $this->ids !== [] ? array_map('strval', $this->ids) : [ListTable::NULL]];
    }

    public function fixedConditions(): array
    {
        return $this->program !== null ? ['アフィリエイト提携先' => $this->program->name] : [];
    }

    /**
     * 1つの画面に一覧が3つあるため、URL の引数を分ける
     */
    public function prefix(): string
    {
        return $this->type() . '_';
    }

    public function emptyText(): string
    {
        return '本文にこのプログラムのリンクがある' . ($this->type() === 'posts' ? '投稿' : '固定ページ') . 'はありません。';
    }
}
