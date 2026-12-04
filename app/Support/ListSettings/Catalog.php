<?php

namespace App\Support\ListSettings;

/**
 * 一覧の表示項目の設定（D-153。docs/BLOGOS_UI.md 3-9）で、テーブルの構造を読む先。
 * BlogOS の DB（BlogosCatalog）と、WordPress の DB（WordPressCatalog）で、同じ形にそろえる。
 */
interface Catalog
{
    /**
     * SQL に書くテーブルの名前（WordPress の DB は「DB名.テーブル名」）
     */
    public function sqlTable(string $table): string;

    /**
     * テーブルの日本語名（なければテーブル名）
     */
    public function label(string $table): string;

    /**
     * 列の一覧（列 => 型。型は number・bool・date・datetime・text・long のどれか）。値を出さない列（秘密の値）は除く
     *
     * @return array<string, string>
     */
    public function columns(string $table): array;

    /**
     * 列が空（NULL）になりうるか
     */
    public function nullable(string $table, string $column): bool;

    /**
     * 主キー（1列でなければ null）
     */
    public function primaryKey(string $table): ?string;

    /**
     * 名前の列（行を見分ける名前。選択のポップアップの名称に使う。なければ null）
     */
    public function nameColumn(string $table): ?string;

    /**
     * 列の日本語名
     */
    public function columnName(string $table, string $column): string;

    /**
     * 決まった値の列の、値 => 意味（決まった値でなければ []）
     *
     * @return array<string, string>
     */
    public function choices(string $table, string $column): array;

    /**
     * この列から1つの行を指す先（1対1）：[列, つながる先のテーブル, つながる先の列]
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public function relations(string $table): array;

    /**
     * このテーブルの行を指している列（1対1・1対多）：[テーブル, 列, 1つの行だけが指すか（1対1）]
     *
     * @return list<array{0: string, 1: string, 2: bool}>
     */
    public function references(string $table): array;

    /**
     * 選択中のブログで絞るテーブルか（blog_id の列で絞る）
     */
    public function scopedByBlog(string $table): bool;

    /**
     * 画面に出す値（日時は日本時間など）
     */
    public function display(string $table, string $column, mixed $value): mixed;

    /**
     * 行の詳細の画面の URL（なければ null）
     */
    public function recordUrl(string $table, mixed $id): ?string;
}
