{{--
    アフィリエイト提携先のポップアップ（D-63-20。以前は画面「アフィリエイトのプログラム」の「プログラムを登録する」の欄。D-33-08）

    新規のモード：メニューの「設定 → アフィリエイト提携先を登録」と、アフィリエイト提携先一覧の一覧パネルの新規（＋）のアイコンで開く（data-modal-open="affiliate-program-modal"。layouts/header から読み込む）。
      登録の後は、開いていた画面に戻り、このポップアップを開いて結果を出す（session の affiliate_program_modal）。
      入力の誤りで戻ったときも、ポップアップを開いたままにして誤りを出す（_form）。
    編集のモード（D-160-01）：アフィリエイト提携先の詳細の「詳細」パネルの編集のアイコンで開く（$editProgram を渡す。id は affiliate-program-edit-modal）。
      以前の一覧の行の「保存」と同じ項目（名前・教材の種類・状態・メモ・教材の種類もそろえる）を送る（PUT materials.programs.update）。
      ASP・広告ID（識別子）は、記事のリンクとつなぐ印のため変えられない（値だけ出す）。
      入力の誤りで戻ったときは、ポップアップを開いたままにして誤りを出す（_form は affiliate-program-edit）。
    受け取る値：$editProgram（任意。App\Models\AffiliateProgram。渡すと編集のモード）。画面の変数の $program と重ならない名前にする（layouts/header からも読み込むため）
--}}

@php
    $editProgram ??= null;
    $isEdit = $editProgram !== null;
    $formKey = $isEdit ? 'affiliate-program-edit' : 'affiliate-program';
    $programFailed = old('_form') === $formKey;
    $programOpen = $programFailed || (! $isEdit && session('affiliate_program_modal'));
    // 入力欄の値：誤りで戻ったときは送った値、編集のモードは今の値、新規のモードは空（状態は提携中）
    $programValue = fn (string $field, mixed $default = '') => $programFailed ? old($field) : $default;
@endphp

<div
    id="{{ $isEdit ? 'affiliate-program-edit-modal' : 'affiliate-program-modal' }}"
    class="blog-switch-modal site-modal affiliate-program-modal"
    data-modal-mode="{{ $isEdit ? \App\Support\ModalMode::EDIT : \App\Support\ModalMode::CREATE }}"
    @if ($programOpen) data-modal-autoopen @endif
>

    <div
        class="blog-switch-dialog"
    >

        @include('partials.modal-title', ['title' => 'アフィリエイト提携先', 'tip' => $isEdit
            ? "状態が「申請中・否認・提携終了」のプログラムのリンクは、記事で紹介に使いません（AIの教材の候補から外します）。\nASP・広告IDは、記事のリンクとつなぐ印のため変えられません。\n「教材の種類もそろえる」を入れると、このプログラムの教材の種類を、ここで選んだ種類にそろえます（スクールとして登録した問題集を直す場合など）。"
            : "選択中のブログに、まだ記事で使っていないプログラム（申請中・否認を含む）を登録します。\n状態が「申請中・否認・提携終了」のプログラムのリンクは、記事で紹介に使いません（AIの教材の候補から外します）。\n登録したプログラムは、画面「アフィリエイト提携先一覧」で確認・変更できます。"])

        @if ($programOpen)
            @include('partials.flash')
        @endif

        @if (! $selectedBlog)
            <p>ブログを選んでください（画面上部のブログ切り替え）。</p>

            <div
                class="blog-switch-actions"
            >
                <button type="button" class="btn-secondary" data-modal-close>閉じる</button>
            </div>
        @else
            <form
                method="POST"
                action="{{ $isEdit ? route('materials.programs.update', ['id' => $editProgram->id]) : route('materials.programs.store') }}"
            >

                @csrf
                @if ($isEdit)
                    @method('PUT')
                @endif
                @include('partials.selected-blog-field')
                <input type="hidden" name="_form" value="{{ $formKey }}">

                {{-- 上にラベル、下に入力欄（D-99-01。以前は、項目名と入力欄を表の左右に並べていた） --}}
                @if ($isEdit)
                    {{-- 編集のモード：ASP・広告ID（識別子）は変えられない（値だけ出す。D-160-01） --}}
                    <div class="modal-field-row">
                        <label class="modal-field">
                            <span class="modal-label">ASP</span>
                            <input type="text" value="{{ $editProgram->asp }}" disabled>
                        </label>
                        <label class="modal-field">
                            <span class="modal-label">識別子</span>
                            <input type="text" value="{{ $editProgram->program_key }}" disabled>
                        </label>
                    </div>
                @else
                    <label class="modal-field">
                        <span class="modal-label">ASP</span>
                        <select name="asp">
                            <option value="moshimo" @selected($programFailed && old('asp') === 'moshimo')>もしもアフィリエイト</option>
                            <option value="a8" @selected($programFailed && old('asp') === 'a8')>A8.net</option>
                            <option value="other" @selected($programFailed && old('asp') === 'other')>その他</option>
                        </select>
                    </label>
                    <label class="modal-field">
                        <span class="modal-label">広告ID @include('partials.tip', ['tip' => 'もしもアフィリエイトの広告IDは、リンクの p_id= の数字です。'])</span>
                        <input type="text" name="external_id" value="{{ $programFailed ? old('external_id') : '' }}" required>
                    </label>
                @endif
                {{-- 並び：ASP → 広告ID → 教材の種類・状態（左右に並べる） → 名前 → メモ（D-106） --}}
                @php
                    $kindValue = $programValue('material_kind', $editProgram?->material_kind?->value ?? '');
                    $statusValue = $programValue('status', $editProgram?->status->value ?? 'active');
                @endphp
                <div class="modal-field-row">
                    <label class="modal-field">
                        <span class="modal-label">教材の種類</span>
                        <select name="material_kind">
                            <option value="">（決めない）</option>
                            @foreach (\App\Enums\MaterialKind::cases() as $option)
                                <option value="{{ $option->value }}" @selected($kindValue === $option->value)>{{ $option->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="modal-field">
                        <span class="modal-label">状態</span>
                        <select name="status">
                            @foreach (\App\Enums\AffiliateProgramStatus::cases() as $option)
                                <option value="{{ $option->value }}" @selected($statusValue === $option->value)>{{ $option->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                @if ($isEdit)
                    {{-- 以前の一覧の行の「教材の種類もそろえる」（D-33-08） --}}
                    <p><label><input type="checkbox" name="align_kind" value="1" @checked($programFailed && old('align_kind'))> 教材の種類もそろえる</label></p>
                @endif
                <label class="modal-field">
                    <span class="modal-label">名前</span>
                    <input type="text" name="name" value="{{ $programValue('name', $editProgram?->name ?? '') }}" required>
                </label>
                <label class="modal-field">
                    <span class="modal-label">メモ</span>
                    @if ($isEdit)
                        {{-- 編集のモードは、今のメモを全部見られるよう複数行（以前の一覧の行と同じ） --}}
                        <textarea name="memo" rows="3">{{ $programValue('memo', $editProgram->memo ?? '') }}</textarea>
                    @else
                        <input type="text" name="memo" value="{{ $programValue('memo', '') }}">
                    @endif
                </label>

                <div
                    class="blog-switch-actions"
                >
                    @include('partials.modal-submit', ['mode' => $isEdit ? \App\Support\ModalMode::EDIT : \App\Support\ModalMode::CREATE])
                    <button type="button" class="btn-secondary" data-modal-close>キャンセル</button>
                </div>

            </form>
        @endif

    </div>

</div>
