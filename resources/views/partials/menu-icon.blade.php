{{--
    ヘッダーのメニューの種類のアイコン（記事・収益・画像・分析・管理・履歴・設定・情報。BlogOS で用意した形。D-205-01）。
    線だけの形（stroke-width 1.5・丸い端）で、色は文字の色（currentColor）。大きさは CSS で決める
    （ironman は英字と日本語の2行分の高さ。css/components/menu.css。blank は出さない。public/css/blogos.css）。
    受け取る値：$menuIconKey（種類の key）。形のない種類は、何も出さない
--}}
@php
    // 種類（App\Support\DashboardLinks・MenuItems の key）ごとの形（SVG の中身。24×24）
    $menuIconPaths = [
        'articles' => '<path d="M6 2.8h8.2L19 7.6v13.6H6z"/><path d="M14 2.8v5h5"/><path d="M8.8 11.5h7.4M8.8 14.5h7.4M8.8 17.5h4.6"/>', // 書類
        'revenue' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="6.4" opacity=".45"/><path d="M8.8 7.6 12 11.8l3.2-4.2M12 11.8v5.4M9.3 12.6h5.4M9.3 15h5.4"/>', // 円のコイン
        'images' => '<rect x="2.8" y="4.5" width="18.4" height="15" rx="1.2"/><circle cx="8.3" cy="9.4" r="1.8"/><path d="m3.2 17.6 5.4-5 3.6 3.2 3.2-3.4 5.4 5.2"/>', // 写真
        'analytics' => '<path d="M3.5 3.5v17h17"/><path d="m6.8 15.5 3.8-4.4 3.2 2.6 5.4-6.2"/><circle cx="10.6" cy="11.1" r="1" fill="currentColor"/><circle cx="13.8" cy="13.7" r="1" fill="currentColor"/><circle cx="19.2" cy="7.5" r="1" fill="currentColor"/>', // 折れ線グラフ
        'system' => '<rect x="6" y="6" width="12" height="12" rx="1.2"/><rect x="9.3" y="9.3" width="5.4" height="5.4" opacity=".6"/><path d="M9 2.6V6M12 2.6V6M15 2.6V6M9 18v3.4M12 18v3.4M15 18v3.4M2.6 9H6M2.6 12H6M2.6 15H6M18 9h3.4M18 12h3.4M18 15h3.4"/>', // 電子回路のチップ
        'history' => '<path d="M3.6 12a8.4 8.4 0 1 0 2.5-6"/><path d="M3.2 3.6v4.2h4.2"/><path d="M12 7.4V12l3.2 2"/>', // 戻る矢印つきの時計
        'setting' => '<circle cx="12" cy="12" r="3.1"/><path d="M12 2.6 13.6 5l2.8-.7.8 2.8 2.8.8-.7 2.8L21.4 12 19.3 13.6l.7 2.8-2.8.8-.8 2.8-2.8-.7L12 21.4 10.4 19.3l-2.8.7-.8-2.8-2.8-.8.7-2.8L2.6 12 4.7 10.4 4 7.6l2.8-.8.8-2.8 2.8.7z"/>', // 歯車
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 10.8v6"/><circle cx="12" cy="7.6" r="1" fill="currentColor"/>', // i の印
    ];
@endphp
@if (isset($menuIconPaths[$menuIconKey]))
    <svg class="site-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $menuIconPaths[$menuIconKey] !!}</svg>
@endif
