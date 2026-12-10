{{--
    教材の「企画」のポップアップ（AI のモード。partials/ai-modal。記事の企画・子カテゴリの企画と同じ形。D-172-01）。
    AI で、カテゴリの読者に紹介できそうな新しい教材の候補を探す（以前の画面「AIで新しい教材の候補を探す」/materials/discover）。
    教材一覧の一覧パネルと、教材案一覧の「新しい教材の候補」パネルの題名の行の AI（OpenAI）のアイコン（aiModal => 'material-discovery-modal'、ツールチップ「企画」）から開く（D-172-02）。
    ironman のパネルの切り抜きに閉じ込められないよう、パネルの外に置く（ほかのフォームの中にも置かない）。
    受け取る値：$discoveryCategories・$discoveryApi・$discoveryMethod・$rakuten（App\Http\Controllers\Concerns\BuildsMaterialDiscoveryModal）、
    $discoverySelected（任意。最初に選ぶカテゴリの ID。教材一覧をカテゴリで絞り込んでいるときは、そのカテゴリ）
--}}
@include('partials.ai-modal', [
    'id'         => 'material-discovery-modal',
    'title'      => '教材の企画',
    'tip'        => "カテゴリの記事のタイトルを AI に渡し、そのカテゴリの読者に紹介できそうな新しい教材の候補を探します。登録済みの教材は除きます。\n"
        . "候補は教材案一覧の「新しい教材の候補」で内容を確かめ、アフィリエイトのリンク（もしも・Udemy）を作って貼り付けてから登録します。\n"
        . '書籍は、楽天ブックスAPIで探した本の一覧も AI に渡します' . ($rakuten ? '' : '（楽天ウェブサービスのアプリIDが設定されていないため、今は使いません）') . '。',
    'action'     => route('materials.discover.store'),
    'formName'   => 'material-discovery',
    'fields'     => 'materials.partials.discovery-fields',
    'fieldsData' => ['categories' => $discoveryCategories, 'selected' => $discoverySelected ?? 0],
    'api'        => $discoveryApi,
    'method'     => $discoveryMethod,
    'webSearch'  => true,
    'prefix'     => 'discover',
])
