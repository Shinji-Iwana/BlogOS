{{--
    画面のパネル（右パネル）の枠（D-59）。全画面のヘッダー（layouts/header）と、アニメーションを見比べる画面の、縮めたトップページ（animations/stage。D-198）で使う。
    開く・閉じるは public/js/blogos.js
--}}
<aside id="screen-drawer" class="screen-drawer" aria-label="画面のパネル" aria-hidden="true">
    {{-- 見出しの行とパンくずリストを、ヘッダー（BlogOS とメニューバー）と同じく、ひとまとまりに見せる（D-75） --}}
    <div class="screen-drawer-top">
        <div class="screen-drawer-head">
            {{-- 声の操作の状態（聞いている・考えている・話している）。狭い画面で、アークリアクターの代わりに光る --}}
            <span class="screen-drawer-signal" aria-hidden="true"></span>
            <span class="screen-drawer-code">SCREEN</span>
            <span class="screen-drawer-title" id="screen-drawer-title"></span>
            {{-- パネルの中の画面だけを読み込み直す（ブラウザの再読み込みは、トップページを開き直してパネルが消えるため。D-112-01） --}}
            <button type="button" class="btn-secondary screen-drawer-reload" id="screen-drawer-reload" title="再読み込み" aria-label="再読み込み">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12a8 8 0 1 1-2.34-5.66"/><path d="M20 4v5h-5"/></svg>{{-- 幅のない文字で1行の高さを持たせ、文字で決まる閉じる（×）と高さをそろえる --}}<span aria-hidden="true">&#8203;</span>
            </button>
            {{-- 全画面で開く：パネルの中の画面を、ふつうの画面として開くリンク。再読み込みと同じ形のアイコン（四隅に向く矢印。D-159-02） --}}
            <a href="#" class="btn-secondary panel-icon-button panel-icon-link screen-drawer-full" id="screen-drawer-full" title="全画面で開く" aria-label="全画面で開く">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 9V4h5"/><path d="M4 4l6 6"/><path d="M20 9V4h-5"/><path d="M20 4l-6 6"/><path d="M4 15v5h5"/><path d="M4 20l6-6"/><path d="M20 15v5h-5"/><path d="M20 20l-6-6"/></svg><span aria-hidden="true">&#8203;</span>
            </a>
            <button type="button" class="btn-secondary screen-drawer-close" id="screen-drawer-close" title="閉じる" aria-label="閉じる">×</button>
        </div>
        {{-- パンくずリスト（パネルの中で開いた画面の順番。前の画面の名前を押すと戻る。最初の画面から出す。D-75） --}}
        <nav class="screen-drawer-crumbs" id="screen-drawer-crumbs" aria-label="パネルの中で開いた画面" hidden></nav>
    </div>
    <iframe class="screen-drawer-frame" id="screen-drawer-frame" title="画面"></iframe>
</aside>
