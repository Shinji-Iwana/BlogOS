{{--
    一覧の履歴パネル（一覧パネルの下。一覧の対象のテーブルに変更履歴のテーブルがあるとき。partials/list/list-panel が出す。D-153-12。パネルの題名は「履歴」。以前は「変更履歴」。D-184-01。docs/BLOGOS_UI.md 3-8・3-9）。
    形は一覧パネルと同じ（「検索条件」→「全○件」→ 表 → ページ送り）。題名は「履歴」、アイコンは DB と設定（歯車）の2つだけ。
    行は、一覧の検索条件に合う行の変更履歴（App\Support\ListSettings\Definitions\HistoryList）。「検索条件」の表は、一覧パネルと同じ。
    外せない項目は ID（履歴の詳細を開くリンク）と更新日時。並べ替えていないときは、更新日時の新しい順。
    DB のアイコンは、一覧の検索条件を引き継いで、変更履歴のテーブルの DB確認の一覧を開く。受け取る値：$list（変更履歴の ListTable）
--}}
@include('partials.list.list-panel', [
    'list'        => $list,
    'title'       => '履歴',
    'dbUrl'       => route('database.blogos-db.index', ['table' => $list->definition->table()]),
    'dbTitle'     => '変更履歴一覧',
    'createModal' => null,
    'aiModal'     => null,
    'aiTitle'     => null,
    'rowActions'  => null,
    'before'      => null,
    'after'       => null,
])
