{{--
    画像の「企画」のポップアップ（AI のモード。partials/ai-modal。記事の企画・子カテゴリの企画・教材の企画と同じ形。D-175-01）。
    AI で図を作る（以前は画面「画像」の「AI で図を作る」の枠。項目と送り先 images.design は同じ）。
    画面「画像」の一覧パネルの題名の行の AI（OpenAI）のアイコン（aiModal => 'image-design-modal'、ツールチップ「企画」）から開く（D-175-02）。
    ironman のパネルの切り抜きに閉じ込められないよう、パネルの外に置く。
    受け取る値：$api（App\Http\Controllers\Images\ImageController::apiSummary）、$formats、$target（任意。?target= で開いたときの図を載せる記事。あればポップアップを開いた状態にする）
--}}
@include('partials.ai-modal', [
    'id'         => 'image-design-modal',
    'title'      => '図の企画',
    'tip'        => "記事の説明を助ける図を AI で作ります。\n"
        . "図解は AI が SVG で作り、画面で確かめて PNG にします。例え話・概念のイメージなど、イラストの方が伝わる場合は、AI がイラストを選び、画像モデルで作ります。\n"
        . '作った図は、画像詳細で確かめて確認済みにしてから、WordPress のメディアに登録して記事で使います。',
    'action'     => route('images.design'),
    'formName'   => 'image-design',
    'fields'     => 'images.partials.design-fields',
    'fieldsData' => ['formats' => $formats, 'target' => $target],
    'api'        => $api,
    'method'     => config('blogos.ai.methods.image_design', 'manual'),
    'prefix'     => 'design',
    'note'       => "AI がイラストを選んだ場合、API実行なら続けて画像モデル（{$api['imageModel']} / {$api['quality']}）で作ります（1枚あたり数セント〜）。",
    'autoOpen'   => filled($target),
])
