{{--
    子カテゴリの「企画」のポップアップ（AI のモード。partials/ai-modal。D-150-02）。カテゴリ一覧と子カテゴリ案一覧で共通（D-155-02）。
    一覧パネルの題名の行の AI（OpenAI）のアイコン（aiModal => 'category-planning-modal'、ツールチップ「企画」）から開く。
    ironman のパネルの切り抜きに閉じ込められないよう、パネルの外に置く。
    受け取る値：$planningParents・$api・$method（App\Http\Controllers\Concerns\BuildsCategoryPlanningModal）
--}}
@include('partials.ai-modal', [
    'id'         => 'category-planning-modal',
    'title'      => '子カテゴリの企画',
    'action'     => route('topics.store'),
    'formName'   => 'category-planning',
    'fields'     => 'categories.suggestions.partials.planning-fields',
    'fieldsData' => ['planningParents' => $planningParents],
    'api'        => $api,
    'method'     => $method,
    'webSearch'  => true,
    'note'       => 'Web検索ありの API 実行で、1回あたり約 $0.05 です。',
])
