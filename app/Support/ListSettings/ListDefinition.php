<?php

namespace App\Support\ListSettings;

use Closure;
use Illuminate\Database\Query\Builder;

/**
 * 一覧の表示項目の設定をする一覧の定義（画面の一覧ごとに1つ。D-153。docs/BLOGOS_UI.md 3-9）。
 *
 * 一覧の対象のテーブルと、行の絞り方（選択中のブログなど）・決まった並び・最初の設定（今の画面と同じ列。⑦）・計算した項目（④）を決める。
 * 選べる1対1・1対多のテーブルは、テーブルのつながり（Catalog）から ListTable が作る。
 */
abstract class ListDefinition
{
    /**
     * 設定を残すキー（system_settings の list_columns.{キー}）。画面の一覧ごとに別（C）
     */
    abstract public function key(): string;

    /**
     * 一覧の名前（ポップアップの説明に出す。例：カテゴリ一覧）
     */
    abstract public function title(): string;

    /**
     * 一覧の対象のテーブル
     */
    abstract public function table(): string;

    /**
     * 最初の設定（設定を保存していないときの表示項目。今の画面と同じ列・今の条件の項目を検索可。⑦）。
     * ID（主キー）は、書かなくても左端に入る
     *
     * @return list<array{key: string, label?: string|null, search?: bool}>
     */
    abstract public function defaults(): array;

    public function catalog(): Catalog
    {
        return app(BlogosCatalog::class);
    }

    /**
     * 一覧に出す行の絞り方（例：選択中のブログ・WordPress で削除されたものを除く）。$alias は一覧の対象のテーブルの別名
     */
    public function scope(Builder $query, string $alias): void
    {
    }

    /**
     * 見出しで並べ替えていないときの並び（同じ値の行の並びにも使う）。既定は主キーの降順（新しい順）
     */
    public function defaultOrder(Builder $query, string $alias): void
    {
        $key = $this->catalog()->primaryKey($this->table());
        if ($key !== null) {
            $query->orderByDesc("{$alias}.{$key}");
        }
    }

    /**
     * 計算した項目（④）。キー => [name：日本語名、type：型、sql：値を読む SQL（別名 => SQL。並べ替え・検索に使う）、
     * load：sql がないときに、行の主キーの一覧から値を読む、filter：条件パネルの欄の形（省略時は型から決める。null なら検索可にできない）、format：セルに出す形]
     *
     * @return array<string, array{name: string, type: string, sql?: Closure(string): string, load?: Closure, filter?: string|null, format?: Closure}>
     */
    public function computed(): array
    {
        return [];
    }

    /**
     * セルに出す形を、項目ごとに決める（項目のキー => (値, 行) => 出す値）。決めていない項目は、型から決める
     *
     * @return array<string, Closure(mixed, object): mixed>
     */
    public function formats(): array
    {
        return [];
    }

    /**
     * 選ぶ欄に出さないテーブル（キー）。例：計算した項目で同じ値を出すもの
     *
     * @return list<string>
     */
    public function hiddenSources(): array
    {
        return [];
    }

    /**
     * テーブルの日本語名を、一覧ごとに決める（キー => 名前）
     *
     * @return array<string, string>
     */
    public function sourceLabels(): array
    {
        return [];
    }

    /**
     * 行の詳細の画面の URL（ID のリンクと、1対1のテーブルの名前の項目のリンク）。既定は DB確認の画面の詳細
     */
    public function recordUrl(string $table, mixed $id): ?string
    {
        return $this->catalog()->recordUrl($table, $id);
    }

    /**
     * いつもの条件（検索の条件とは別に、いつも絞っていること。一覧パネルの「検索条件」の表の上に出す。項目名 => 値）
     *
     * @return array<string, string>
     */
    public function fixedConditions(): array
    {
        return [];
    }

    /**
     * 行がないときの文
     */
    public function emptyText(): string
    {
        return '条件に合うデータがありません。';
    }

    /**
     * URL の引数の頭（1つの画面に一覧が2つあるときに分ける。②）
     */
    public function prefix(): string
    {
        return '';
    }

    /**
     * 条件パネルの「検索」で残す、この画面の URL の引数（例：DB確認の画面の column・value）
     *
     * @return list<string>
     */
    public function keepParams(): array
    {
        return [];
    }
}
