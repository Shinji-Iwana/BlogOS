<?php

namespace App\Support\ListSettings;

use Closure;

/**
 * 一覧の項目（表示項目のポップアップの1行。D-153）。
 *
 * type：number・bool・date・datetime・text・long（集計は number）
 * filter：条件パネルの欄の形（text：「含む」、range：範囲、choice：決まった値の選ぶ欄（複数選べる）、pick：選択のポップアップ。null なら検索可にできない）
 * expression：値を読む SQL（null なら、並べ替え・検索ができない。値は $load で読む）
 */
final class ListItem
{
    /**
     * @param  array<string, string>  $choices  決まった値の、値 => 意味
     * @param  Closure(list<int|string>): array<int|string, mixed>|null  $load  計算した項目の値を、行の主キーの一覧から読む（主キー => 値）
     * @param  Closure(mixed, object): mixed|null  $format  セルに出す形（値, 行）。HtmlString を返すと、そのまま出す
     */
    public function __construct(
        public readonly string $key,
        public readonly ListSource $source,
        public readonly ?string $column,
        public readonly string $name,
        public readonly string $qualified,
        public readonly string $type,
        public readonly ?string $filter,
        public readonly ?string $expression,
        public readonly array $choices = [],
        public readonly bool $nullable = true,
        public readonly bool $fixed = false,
        public readonly ?Closure $load = null,
        public readonly ?Closure $format = null,
        public readonly ?string $columnName = null,
    ) {
    }

    public function searchable(): bool
    {
        return $this->filter !== null;
    }

    public function sortable(): bool
    {
        return $this->expression !== null;
    }

    /**
     * 値を右に寄せる項目（数・件数。BLOGOS_UI 3-6）
     */
    public function numeric(): bool
    {
        return $this->type === 'number';
    }
}
