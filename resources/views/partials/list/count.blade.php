{{--
    共通の一覧の形の、表の上の件数の行「全 ○件」（一覧パネル・画面で集めた行の表など。docs/BLOGOS_UI.md 3-8）。
    「全」と数字の間に半角の空白を入れ、「件」は数字より少し小さくする（D-217-04）。
    ページ送り（public/js/blogos.js。D-215-01）は、この行（.list-count）から表の下のページ送りまでを入れ替える。
    受け取る値：$total（全体の件数）
--}}
<p class="list-count">全 {{ number_format($total) }}<span class="num-unit">件</span></p>
