<?php

namespace App\Support\ListSettings;

use App\Support\ListSettings\Definitions\CategoryList;

/**
 * 表示項目の設定をする一覧の一覧（一覧のキー => 定義）。表示項目のポップアップの「更新」で、どの一覧の設定かを決める
 */
final class ListDefinitions
{
    /**
     * 一覧のキーが決まっている一覧
     *
     * @var array<string, class-string<ListDefinition>>
     */
    protected const FIXED = [
        'categories' => CategoryList::class,
    ];

    public static function find(string $key): ?ListDefinition
    {
        $class = self::FIXED[$key] ?? null;

        return $class !== null ? app($class) : null;
    }
}
