{{--
    共通の一覧の形（全○件・表・全○件を表示とページ送り。docs/BLOGOS_UI.md 3-8）で、表示項目のポップアップ（partials/list/settings-modal）のない画面の表の動き。
    15行分（折り返しのない1行×15行）を超える分を表の中でスクロールする高さと、ページ送りで表を入れ替えた後の測り直し（public/js/list-settings.js。D-192-01・D-216-01）。
    list-settings.js は、同じ画面で何度読んでも1回だけ動く。
--}}
@once
    <script src="{{ asset('js/list-settings.js') }}?v={{ @filemtime(public_path('js/list-settings.js')) }}" defer></script>
@endonce
