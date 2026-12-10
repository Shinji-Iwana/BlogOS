{{--
    記事の「企画」のポップアップ（AI のモード。partials/ai-modal。子カテゴリの企画と同じ形。D-156-02）。記事案一覧と投稿一覧で共通（D-172-03）。
    一覧パネルの題名の行の AI（OpenAI）のアイコン（aiModal => 'topic-planning-modal'、ツールチップ「企画」）から開く。
    ironman のパネルの切り抜きに閉じ込められないよう、パネルの外に置く。
    受け取る値：$categories・$counts・$kinds・$api・$method（App\Http\Controllers\Concerns\BuildsTopicPlanningModal）、
    $selected（任意。最初に選ぶカテゴリの ID。0 なら最初のカテゴリ）、$autoOpen（任意。画面を開いたときにポップアップを開く）
--}}
@include('partials.ai-modal', [
    'id'         => 'topic-planning-modal',
    'title'      => '記事の企画',
    'action'     => route('topics.store'),
    'formName'   => 'topic-planning',
    'fields'     => 'topics.partials.planning-fields',
    'fieldsData' => ['categories' => $categories, 'counts' => $counts, 'selected' => $selected ?? 0, 'kinds' => $kinds],
    'api'        => $api,
    'method'     => $method,
    'webSearch'  => true,
    'note'       => 'Web検索ありの API 実行で、1回あたり約 $0.05 です。',
    'autoOpen'   => $autoOpen ?? false,
])
