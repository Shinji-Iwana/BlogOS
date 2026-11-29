{{--
    DB確認の画面の見出し（h1）の左に付ける、どちらの DB の画面かのアイコン（D-135-01。docs/BLOGOS_UI.md 2-3）。見出しの開始タグのすぐ後ろに置く。
    BlogOS の DB のテーブルの画面（/database/blogos-db/…）：アークリアクター。WordPress の DB のテーブルの画面（/database/wordpress-db/…）：WordPress。
    形は、送るボタンの名前の左のアイコン（partials/button-icon。D-121-01）と同じ。色は見出しの文字の色（currentColor）。ツールチップは出さない（利用者の判断）。
    受け取る値：$to（App\Support\ButtonIcon::WORDPRESS / BLOGOS）
--}}
@if ($to === \App\Support\ButtonIcon::WORDPRESS)
@php($dbTitleIconId = \App\Support\ButtonIcon::nextId())
<span class="page-title-icon" data-db-title-icon="wordpress" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><defs><mask id="{{ $dbTitleIconId }}" maskUnits="userSpaceOnUse" x="0" y="0" width="24" height="24"><rect width="24" height="24" fill="#fff"/><g fill="none" stroke="#000" stroke-width="1.9"><path d="M5.7 8.3l3.7 10.1 2.4-6.4"/><path d="M10.6 8.3l3.9 10.1 3-8.2c.5-1.4.3-2.6-.4-3.6"/><path d="M4.3 8.1h3M9.4 8.1h3" stroke-width="1.2"/></g></mask></defs><circle cx="12" cy="12" r="10.9" fill="none" stroke="currentColor" stroke-width="1.2"/><circle cx="12" cy="12" r="9" fill="currentColor" mask="url(#{{ $dbTitleIconId }})"/></svg></span>@else
<span class="page-title-icon" data-db-title-icon="blogos" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" focusable="false"><circle cx="12" cy="12" r="10.4" stroke="currentColor" stroke-width="1.6"/><circle cx="12" cy="12" r="7.4" stroke="currentColor" stroke-width="2.2" stroke-dasharray="2.4 1.5"/><path d="M7.5 9.3h9L12 17.1z" stroke="currentColor" stroke-width="1.3" stroke-linejoin="round"/><circle cx="12" cy="12" r="1.7" fill="currentColor"/></svg></span>@endif
