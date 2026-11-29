<?php

namespace App\Support;

/**
 * 一覧表（見出しのある表）の列の並びの共通のルール（D-139-01。docs/BLOGOS_UI.md 3-7）。
 *
 * 「ID」「名前」「作成日」「更新日」「同期日」の列があるときは、左端に「ID」→「名前」、右端に「作成日」→「更新日」→「同期日」の順に並べる。
 * 間の列は、今の順のまま。見出しの言葉が違っても、意味が同じものは同じに扱う（例：name・名前・title・タイトル は「名前」）。
 * DB の列の名前で並べる一覧（BlogOS の DB・WordPress の DB・取り込んだWordPressのデータの一覧）はこのクラスで並べ、画面ごとに見出しを書く一覧は、画面の部品でこの順に書く。
 */
final class ListColumns
{
    /**
     * 意味ごとの、列の名前・見出し（右端のものは、この順に並べる）
     */
    public const KINDS = [
        'id'      => ['id', 'ID', '#'],
        'name'    => ['name', '名前', '表示名', 'display_name', 'title', 'タイトル', '名前・タイトル', 'title_raw', 'post_title'],
        'created' => ['created_at', '作成日', '作成日時', '登録日時', '作った日時'],
        'updated' => ['updated_at', '更新日', '更新日時', '変更日時', 'changed_at', 'wordpress_modified', 'wordpress_modified_gmt', 'post_modified', 'post_modified_gmt', 'last_update'],
        'synced'  => ['synced_at', '同期日', '同期日時', 'fetched_at', '取得日時'],
    ];

    /**
     * 列の意味（id・name・created・updated・synced。どれでもなければ null）
     */
    public static function kind(string $column): ?string
    {
        foreach (self::KINDS as $kind => $names) {
            if (in_array($column, $names, true)) {
                return $kind;
            }
        }

        return null;
    }

    /**
     * ルールの順に並べる。$id は「ID」に当たる列（主キー。null なら id・ID・#）。「名前」は最初の1つだけを左へ寄せる
     *
     * @param  list<string>  $columns
     * @return list<string>
     */
    public static function order(array $columns, ?string $id = null): array
    {
        $isId = fn (string $column) => $id !== null ? $column === $id : self::kind($column) === 'id';
        $left = array_slice(array_values(array_filter($columns, $isId)), 0, 1);
        $left = [...$left, ...array_slice(array_values(array_filter($columns, fn ($column) => ! $isId($column) && self::kind($column) === 'name')), 0, 1)];
        $right = self::rightEnd(array_values(array_filter($columns, fn ($column) => ! $isId($column))));
        $middle = array_values(array_filter($columns, fn ($column) => ! in_array($column, $left, true) && ! in_array($column, $right, true)));

        return [...$left, ...$middle, ...$right];
    }

    /**
     * 右端に並べる列（作成日 → 更新日 → 同期日の順）
     *
     * @param  list<string>  $columns
     * @return list<string>
     */
    public static function rightEnd(array $columns): array
    {
        $right = [];
        foreach (['created', 'updated', 'synced'] as $kind) {
            $found = array_values(array_filter($columns, fn ($column) => self::kind($column) === $kind));
            usort($found, fn ($a, $b) => array_search($a, self::KINDS[$kind], true) <=> array_search($b, self::KINDS[$kind], true));
            $right = [...$right, ...$found];
        }

        return $right;
    }
}
