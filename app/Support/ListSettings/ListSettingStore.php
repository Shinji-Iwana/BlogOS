<?php

namespace App\Support\ListSettings;

use App\Models\SystemSetting;

/**
 * 一覧の表示項目の設定の保存先（D-153-05）。BlogOS 全体の設定（system_settings）に、キー「list_columns.{一覧のキー}」で JSON を入れる。
 * ブログごとではなく、画面の一覧ごとに1つ（C）。設定を保存していない一覧は、定義の最初の設定（⑦）で出す。
 *
 * JSON の形：[{"key": 項目のキー, "label": 表示ラベル（空なら null）, "search": 検索可}, …]（上から順に、表の左から並べる）
 */
final class ListSettingStore
{
    public const PREFIX = 'list_columns.';

    /** 表示ラベルの長さの上限 */
    public const LABEL_MAX = 50;

    /**
     * 保存した設定（なければ最初の設定）を、今の項目に合わせて整えて読む
     *
     * @return list<array{key: string, label: string|null, search: bool}>
     */
    public static function load(ListTable $table): array
    {
        $saved = SystemSetting::value(self::PREFIX . $table->definition->key());
        $decoded = $saved !== null ? json_decode($saved, true) : null;

        return self::normalize($table, is_array($decoded) ? $decoded : $table->definition->defaults());
    }

    /**
     * 設定を保存する（整えた後の設定を返す）
     *
     * @param  array<int, mixed>  $settings
     * @return list<array{key: string, label: string|null, search: bool}>
     */
    public static function save(ListTable $table, array $settings, ?int $userId): array
    {
        $normalized = self::normalize($table, $settings);
        SystemSetting::put(self::PREFIX . $table->definition->key(), json_encode($normalized, JSON_UNESCAPED_UNICODE), $userId);

        return $normalized;
    }

    /**
     * 整える：知らない項目・重なった項目を除き、表示ラベルを切り詰め、検索できない項目の検索可を外し、ID（外せない項目）を一番上に置く
     *
     * @param  array<int, mixed>  $settings
     * @return list<array{key: string, label: string|null, search: bool}>
     */
    public static function normalize(ListTable $table, array $settings): array
    {
        $items = $table->items();
        $fixed = $table->fixedItems();
        $normalized = [];
        $seen = [];
        foreach ($settings as $setting) {
            $key = is_array($setting) ? ($setting['key'] ?? null) : null;
            if (! is_string($key) || ! isset($items[$key]) || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $label = is_string($setting['label'] ?? null) ? trim($setting['label']) : '';
            $normalized[] = [
                'key'    => $key,
                'label'  => $label !== '' ? mb_substr($label, 0, self::LABEL_MAX) : null,
                'search' => (bool) ($setting['search'] ?? false) && $items[$key]->searchable() && $table->definition->filterable(),
            ];
        }

        // 外せない項目は、一番上に、ID・定義の fixedColumns の順で置く（設定になければ、最初の設定の表示ラベルで足す）
        $defaults = array_column(array_filter($table->definition->defaults(), 'is_array'), null, 'key');
        $top = [];
        foreach ($fixed as $item) {
            $index = array_search($item->key, array_column($normalized, 'key'), true);
            if ($index !== false) {
                $top[] = $normalized[$index];
                array_splice($normalized, $index, 1);
            } else {
                $top[] = ['key' => $item->key, 'label' => $defaults[$item->key]['label'] ?? null, 'search' => false];
            }
        }

        return [...$top, ...$normalized];
    }
}
