{{--
    パネルの題名の行（D-126-01・D-128-01。docs/BLOGOS_UI.md 2-5）。パネル（section.panel）の最初の h2 として置く。
    題名の右端に、操作のアイコンを並べる：左からモード（新規（＋）・編集（鉛筆）・削除（ごみ箱）・AI（OpenAI）・アップロード）→ DB（円柱）→ 設定（歯車）の順（D-153-01。以前は DB・新規・編集・削除。D-143-03・D-150-02）。
    ・設定（歯車）：押すと、一覧の表示項目のポップアップを編集のモードで開く（$settingsModal。ツールチップは「表示項目」。一覧のパネルに置く。D-153-01）
    ・編集：押すと、編集のポップアップを開く（$editModal）。押したときに何を開くか（ポップアップか、画面か）は、画面ごとに決める（D-128-01）
    ・削除：押すと、共通の削除のポップアップ（partials/delete-modal）を開く（$deleteModal）
    ・新規（＋）：押すと、新規のモードでポップアップを開く（$createModal。data-modal-mode="create"。一覧のパネルの題名の行に置く。D-141-02）
    ・アップロード（雲と上向きの矢印）：押すと、ファイルを送って登録するポップアップを新規のモードで開く（$uploadModal。data-modal-mode="create"。
      ツールチップは「アップロード」。AI（OpenAI）の右に置く（画面「画像」で「企画」→「アップロード」の順。D-175-02。D-174-02 では新規（＋）の右だった）。
      今は画面「画像」の一覧パネルだけ。D-174-02）
    ・DB（円柱）：押すと、DB確認の画面を開くリンク（$dbUrl。ツールチップは「DB（$dbTitle）」。例：変更履歴パネルの「DB（変更履歴一覧）」。D-134-02）。
      テーマの枠はボタンと同じ見た目（a.panel-icon-link）
    ・AI（OpenAI）：押すと、AI のモードでポップアップ（partials/ai-modal）を開く（$aiModal。data-modal-mode="ai"。ツールチップは $aiTitle。例：子カテゴリ案の「企画」。D-150-02）
    アイコンは、右のパネルの再読み込みと同じ形（btn-secondary）。編集は青、削除は赤の枠と赤のアイコン（panel-icon-delete。D-126-02）。
    マウスを乗せると「新規」「編集」「削除」のツールチップを出す（BLOGOS_UI 1-1）。
    ポップアップを開くだけで何も変えないため、送るボタンのアイコン（WordPress／BlogOS。4-4）は付けない。
    受け取る値：$title（題名。例：詳細・一覧）、$createModal（任意。新規のモードで開くポップアップの id）、$uploadModal（任意。アップロードのポップアップの id）、$editModal（任意。開く編集のポップアップの id）、$deleteModal（任意。開く削除のポップアップの id）、
    $dbUrl・$dbTitle（任意。開く DB確認の画面の URL と、何を開くか。例：変更履歴一覧）、$aiModal・$aiTitle（任意。AI のモードで開くポップアップの id と、ツールチップ。例：企画）、
    $settingsModal（任意。表示項目のポップアップの id）。
    渡さないアイコンは出さない
--}}
<h2 class="panel-title-row">
    <span class="panel-title-text">{{ $title }}</span>
    @if (! empty($createModal) || ! empty($uploadModal) || ! empty($editModal) || ! empty($deleteModal) || ! empty($dbUrl) || ! empty($aiModal) || ! empty($settingsModal))
        <span class="panel-title-icons">
            @if (! empty($createModal))
                <button type="button" class="btn-secondary panel-icon-button" data-modal-open="{{ $createModal }}" data-modal-mode="create" title="新規" aria-label="新規"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg><span aria-hidden="true">&#8203;</span></button>
            @endif
            @if (! empty($editModal))
                <button type="button" class="btn-secondary panel-icon-button" data-modal-open="{{ $editModal }}" title="編集" aria-label="編集"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg><span aria-hidden="true">&#8203;</span></button>
            @endif
            @if (! empty($deleteModal))
                <button type="button" class="btn-secondary panel-icon-button panel-icon-delete" data-modal-open="{{ $deleteModal }}" title="削除" aria-label="削除"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>{{-- 幅のない文字で1行の高さを持たせる（再読み込みのアイコンと同じ） --}}<span aria-hidden="true">&#8203;</span></button>
            @endif
            @if (! empty($aiModal))
                <button type="button" class="btn-secondary panel-icon-button" data-modal-open="{{ $aiModal }}" data-modal-mode="ai" title="{{ $aiTitle ?? 'AI' }}" aria-label="{{ $aiTitle ?? 'AI' }}">@include('partials.openai-icon', ['openaiIconSize' => 14])<span aria-hidden="true">&#8203;</span></button>
            @endif
            @if (! empty($uploadModal))
                {{-- アップロード：雲と上向きの矢印（BlogOS で用意した形。ほかのアイコンと同じ線の太さ。D-174-02）。AI（企画）の右（D-175-02） --}}
                <button type="button" class="btn-secondary panel-icon-button" data-modal-open="{{ $uploadModal }}" data-modal-mode="create" title="アップロード" aria-label="アップロード">@include('partials.upload-icon', ['uploadIconSize' => 14])<span aria-hidden="true">&#8203;</span></button>
            @endif
            @if (! empty($dbUrl))
                <a href="{{ $dbUrl }}" class="btn-secondary panel-icon-button panel-icon-link" title="DB（{{ $dbTitle }}）" aria-label="DB（{{ $dbTitle }}）"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5"/><path d="M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/></svg><span aria-hidden="true">&#8203;</span></a>
            @endif
            @if (! empty($settingsModal))
                {{-- 設定（歯車）：一覧の表示項目のポップアップを、編集のモードで開く（D-153-01） --}}
                <button type="button" class="btn-secondary panel-icon-button" data-modal-open="{{ $settingsModal }}" data-modal-mode="edit" title="表示項目" aria-label="表示項目"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/></svg><span aria-hidden="true">&#8203;</span></button>
            @endif
        </span>
    @endif
</h2>
