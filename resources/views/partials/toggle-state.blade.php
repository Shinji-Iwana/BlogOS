{{--
    有効・無効の値を、トグルボタンの形で出す（一覧・詳細の「有効 / 無効」。見るだけで、押して切り替えはしない。D-219-01。docs/BLOGOS_UI.md 4-3）。
    見た目はポップアップのトグルボタン（partials/toggle）と同じ。文字の「有効」「無効」は、見えない形で残す（読み上げ・検索のため）。
    受け取る値：$toggleState（配列。呼び出し元の変数と混ざらないよう、1つにまとめて渡す）
      on（有効か）、note（任意。下の行に薄く出す添え書き。例：ブログの名前・止められません）
    アニメーションの一覧は、このブラウザの値に public/js/animations.js が is-on と文字を書き換える
--}}
<span class="toggle-track{{ ($toggleState['on'] ?? false) ? ' is-on' : '' }}" aria-hidden="true"><span class="toggle-on">有効</span><span class="toggle-off">無効</span><span class="toggle-knob"></span></span><span class="visually-hidden" data-toggle-word>{{ ($toggleState['on'] ?? false) ? '有効' : '無効' }}</span>@if (filled($toggleState['note'] ?? null))<span class="text-muted toggle-state-note">{{ $toggleState['note'] }}</span>@endif
