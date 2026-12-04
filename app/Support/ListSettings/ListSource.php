<?php

namespace App\Support\ListSettings;

/**
 * 一覧の表示項目のポップアップの「テーブル」の選ぶ欄の1つ（D-153-02）。
 *
 * kind：
 *   base     一覧の対象のテーブル
 *   one      1対1のテーブル（一覧の対象の列が指す行・一覧の対象を1つの行だけが指すテーブル・その先の1対1（2つ先まで））
 *   many     1対多のテーブル（項目は「集計」（件数）だけ）
 *   computed 計算した項目（その一覧が用意する値。④）
 *
 * キーは、表示項目の設定に残す名前（「キー.列」が項目のキー）。「.」は使わない。
 *   base：base、1対1（この行の列が指す）：列の名前（例：parent_id）、1対1・1対多（ほかの行がこの行を指す）：テーブル@列（例：category_eyecatches@category_id）、
 *   2つ先：1つ目のキー/列の名前（例：category_eyecatches@category_id/media_id）、計算した項目：computed
 */
final class ListSource
{
    /**
     * @param  string  $alias  SQL のテーブルの別名
     * @param  array{from: string, to: string, blog: bool}|null  $join  つなぎ方（from：元の「別名.列」、to：このテーブルの列、blog：blog_id もそろえるか）
     */
    public function __construct(
        public readonly string $key,
        public readonly string $kind,
        public readonly ?string $table,
        public readonly string $label,
        public readonly string $alias,
        public readonly ?array $join = null,
        public readonly ?string $parent = null,
        public readonly ?string $via = null,
    ) {
    }

    /**
     * 選ぶ欄の文字（例：親カテゴリ（1対1）・アイキャッチの画像（1対1。アイキャッチの先）・子カテゴリ（1対多））
     */
    public function optionLabel(): string
    {
        return match ($this->kind) {
            'base'     => "{$this->label}（一覧の対象）",
            'one'      => "{$this->label}（1対1" . ($this->via !== null ? "。{$this->via}の先" : '') . '）',
            'many'     => "{$this->label}（1対多）",
            default    => $this->label,
        };
    }
}
