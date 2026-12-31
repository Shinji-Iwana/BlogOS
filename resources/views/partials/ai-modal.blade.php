{{--
    AI のポップアップ（AI のモード。D-150-01。docs/BLOGOS_UI.md 4-2・4-7）。AI の作業の指示を送る画面で共通に使う。
    パネルの題名の行の AI（OpenAI）のアイコン（partials/panel-title の $aiModal）から開く。

    上から：画面ごとの項目（$fields の部品）→「実行方式」の枠（手動実行・API実行の選択、モデルと推論の深さを左右に半分ずつ、その下の行に Web検索を使う、その下に補足の文（$note）。D-151-02）→ ボタン「実行」「キャンセル」。
    「実行」は、結果を BlogOS の DB に残すため、アークリアクターのアイコンを付ける（4-4）。
    入力の誤り・実行できなかったときは、ポップアップを開いたままにして誤りを出す（_form。D-128-03 と同じ）。

    受け取る値：
      $id（ポップアップの id）、$title（題名）、$tip（任意。題名の右の「?」）、$action（送り先の URL）、$formName（_form の値。誤りで戻ったときに、このポップアップを開くため）、
      $fields（画面ごとの項目の部品の名前）、$fieldsData（任意。その部品に渡す値）、
      $api（configured・models・defaults・webSearch）、$method（標準の実行方式：manual / api）、$webSearch（任意。Web検索を選べるか）、
      $prefix（任意。モデルと推論の深さの組の名前。同じ画面に複数置くとき）、$note（任意。実行方式の枠の中の一番下の補足の文。例：1回あたりの費用の目安）、
      $autoOpen（任意。true なら、画面を開いたときにポップアップを開く。例：記事の企画の「このカテゴリを企画する」から開いたとき。D-156-02）
--}}
@php
    $prefix ??= $id;
    $aiFailed = old('_form') === $formName && $errors->any();
    $defaults = $api['defaults'] ?? ['model' => array_key_first($api['models']), 'effort' => 'medium'];
    $selectedMethod = $aiFailed ? old('execution_method', $method) : ($api['configured'] ? $method : 'manual');
    $old = fn (string $key, mixed $default) => $aiFailed ? old($key, $default) : $default;
@endphp
<div id="{{ $id }}" class="blog-switch-modal site-modal" data-modal-mode="{{ \App\Support\ModalMode::AI }}" @if ($aiFailed || ($autoOpen ?? false)) data-modal-autoopen @endif>
    <div class="blog-switch-dialog">
        @include('partials.modal-title', ['title' => $title, 'tip' => $tip ?? null])

        @if ($aiFailed)
            <ul class="text-error">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif

        <form method="POST" action="{{ $action }}">
            @csrf
            @include('partials.selected-blog-field')
            <input type="hidden" name="_form" value="{{ $formName }}">

            {{-- 画面ごとの項目 --}}
            @include($fields, ($fieldsData ?? []) + ['aiFailed' => $aiFailed])

            {{-- 実行方式（手動実行・API実行。モデルと推論の深さは左右に半分ずつ、Web検索はその下の行。D-150-01） --}}
            <fieldset class="ai-modal-method">
                <legend>実行方式</legend>
                <p>
                    <label><input type="radio" name="execution_method" value="manual" @checked($selectedMethod === 'manual')> 手動実行（指示文をChatGPT等に貼り付けて実行し、回答を貼り付けます。追加の料金はかかりません）</label><br>
                    <label><input type="radio" name="execution_method" value="api" @checked($selectedMethod === 'api') @disabled(! $api['configured'])> API実行（BlogOSがOpenAI APIで実行し、結果を取り込みます。料金がかかります）</label>
                    @unless ($api['configured'])
                        <br><span class="text-error">APIキーが設定されていないため、API実行は選べません（.env の OPENAI_API_KEY）。</span>
                    @endunless
                </p>
                @if ($api['configured'])
                    <div class="modal-field-row">
                        <label class="modal-field">
                            <span class="modal-label">モデル @include('partials.tip', ['tip' => '料金は、1Mトークンあたりの米ドル（入力・出力）。モデルによって、選べる推論の深さが変わります。'])</span>
                            <select name="model" data-model="{{ $prefix }}">
                                @include('partials.ai-model-options', ['models' => $api['models'], 'selected' => $old('model', $defaults['model'])])
                            </select>
                        </label>
                        <label class="modal-field">
                            <span class="modal-label">推論の深さ</span>
                            <select name="reasoning_effort" data-effort="{{ $prefix }}">
                                @include('partials.ai-effort-options', ['selected' => $old('reasoning_effort', $defaults['effort'])])
                            </select>
                        </label>
                    </div>
                    @if ($webSearch ?? false)
                        <p class="ai-modal-web-search">
                            <input type="hidden" name="web_search" value="0">
                            <label><input type="checkbox" name="web_search" value="1" @checked($old('web_search', true))> Web検索を使う（API実行だけ。検索1回ごとに約<span class="num-unit">$</span>{{ $api['webSearch']['cost_per_call'] }}、1回の実行で{{ $api['webSearch']['max_calls'] }}回まで）</label>
                        </p>
                    @endif
                @endif
                {{-- 補足の文（費用の目安など）は、実行方式の枠の中の一番下（Web検索を使うの下。D-151-02） --}}
                @if (! empty($note))
                    <p class="text-muted ai-modal-note">{{ \App\Support\NumUnit::html($note) }}</p>
                @endif
            </fieldset>

            <div class="blog-switch-actions">
                @include('partials.modal-submit', ['mode' => \App\Support\ModalMode::AI])
                <button type="button" class="btn-secondary" data-modal-close>キャンセル</button>
            </div>
        </form>
    </div>
</div>
