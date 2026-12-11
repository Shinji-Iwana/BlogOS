{{--
    残高・課金の登録ポップアップ（D-62。以前は画面「AIの費用と残高」の「登録する」の欄。D-31-04）

    画面「AIの費用と残高（OpenAI）」の「残高の見込み」パネルの編集のアイコン（OpenAIの画面で見た残高。編集のモード）・新規のアイコン（課金額。新規のモード）と、
    残高のお知らせ（partials/ai-credit-notice）のリンクで開く（data-modal-open="credit-balance-modal"・"credit-purchase-modal"。layouts/header から読み込む。D-181。
    以前はメニューの「設定 → OpenAI → OpenAIの画面で見た残高を登録」「課金額を登録」から開いた）。
    残高の欄には、初めから今の「残高の見込み」（AiCreditService::status() の balance。マイナスなら 0）を入れる（D-181-03）。課金額の欄は空。
    テーマ切替・音声操作のポップアップと同じ形。説明は、各項目の「?」のツールチップに出す（partials/tip）。
    日時の欄は、ポップアップを開いた時刻（日本時間）を初めから入れる（data-default-now。layouts/header の JavaScript）。
    登録した後は、開いていた画面に戻る。入力の誤りで戻ったときは、ポップアップを開いたままにして誤りを出す。
--}}

@php
    // 今の残高の見込み（残高のポップアップの初めの額。D-181-03）
    $creditEstimate = app(\App\Services\Ai\AiCreditService::class)->status()['balance'];
    $creditForms = [
        'balance' => [
            'title'  => 'OpenAIの画面で見た残高',
            'route'  => 'ai.credits.balance',
            'tip'    => "OpenAI の API は前払い（チャージした残高から引かれる）です。BlogOS は OpenAI の残高を直接取得できないため、OpenAI の画面で見た残高を登録し、その後のAPI実行の費用の目安を引いて、残高を見込みます。\n登録すると、残高の見込みはこの額から計算し直します（その時点の見込みとの差を記録します）。",
            'amount' => ['label' => '残高（米ドル）', 'tip' => "OpenAI の Billing の画面の Credit balance。\n初めは、今の残高の見込みが入っています。OpenAI の画面で見た額に直してください。"],
            'at'     => '見た日時（日本時間）',
            // 「残高の見込み」パネルの編集のアイコンで開くため、編集のモード（鉛筆・更新。D-181-02）
            'mode'   => 'edit',
            // 初めに入れる額：今の残高の見込み（まだ残高を登録していなければ空。D-181-03）
            'default' => $creditEstimate !== null ? number_format(max(0.0, (float) $creditEstimate), 2, '.', '') : '',
        ],
        'purchase' => [
            'title'  => '課金額',
            'route'  => 'ai.credits.purchase',
            'tip'    => "OpenAI で課金した額を登録すると、残高の見込みに加えます。\n課金の直後に残高も見た場合は、「OpenAIの画面で見た残高」（「残高の見込み」パネルの編集のアイコン）の登録だけでもかまいません。",
            'amount' => ['label' => '課金した額（米ドル）', 'tip' => '残高に加わった額（税を除く）。'],
            'at'     => '課金した日時（日本時間）',
            'mode'   => 'create',
            'default' => '',
        ],
    ];
    $atTip = '日本時間。初めは、このポップアップを開いた時刻が入っています。前に見た・課金した場合は、その日時に直してください（今より後は登録できません）。';
@endphp

@foreach ($creditForms as $kind => $form)
    @php $creditFailed = old('_form') === 'credit-' . $kind && $errors->any(); @endphp

    <div
        id="credit-{{ $kind }}-modal"
        class="blog-switch-modal site-modal credit-modal"
        data-modal-mode="{{ $form['mode'] }}"
        @if ($creditFailed) data-modal-autoopen @endif
    >

        <div
            class="blog-switch-dialog"
        >

            @include('partials.modal-title', ['title' => $form['title'], 'tip' => $form['tip']])

            @if ($creditFailed)
                <ul class="text-error">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            @endif

            <form
                method="POST"
                action="{{ route($form['route']) }}"
            >

                @csrf
                @include('partials.selected-blog-field')
                <input type="hidden" name="_form" value="credit-{{ $kind }}">

                {{-- 上にラベル、下に入力欄（D-99-01）。額と日時は、左右に並べる（D-106） --}}
                <div class="modal-field-row">
                    <label class="modal-field">
                        <span class="modal-label">{{ $form['amount']['label'] }} @include('partials.tip', ['tip' => $form['amount']['tip']])</span>
                        <input type="number" name="amount" step="0.01" min="0" value="{{ $creditFailed ? old('amount') : $form['default'] }}" placeholder="$" required>
                    </label>
                    <label class="modal-field">
                        <span class="modal-label">{{ $form['at'] }} @include('partials.tip', ['tip' => $atTip])</span>
                        <input type="datetime-local" name="occurred_at" value="{{ $creditFailed ? old('occurred_at') : now(config('blogos.display_timezone'))->format('Y-m-d\TH:i') }}" @unless ($creditFailed) data-default-now="{{ config('blogos.display_timezone') }}" @endunless>
                    </label>
                </div>
                <label class="modal-field">
                    <span class="modal-label">メモ</span>
                    <input type="text" name="note" value="{{ $creditFailed ? old('note') : '' }}">
                </label>

                <div
                    class="blog-switch-actions"
                >

                    {{-- 登録・更新（ボタンの名前はモードで決める。D-100-02） --}}
                    @include('partials.modal-submit', ['mode' => $form['mode']])

                    {{-- キャンセル --}}
                    <button
                        type="button"
                        class="btn-secondary"
                        data-modal-close
                    >
                        キャンセル
                    </button>

                </div>

            </form>

        </div>

    </div>
@endforeach
