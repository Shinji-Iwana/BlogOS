{{--
    トップページの中身（お知らせ。D-16-01・D-49。各画面への入口はヘッダーのメニューバー。D-167-01）

    どのテーマでも同じ中身を使う。テーマで並べ方・飾りを変える場合は、
    resources/views/themes/{テーマ名}/dashboard/index.blade.php から、この部品（または dashboard/notices）を読み込む。
    表示するデータは DashboardController が渡す。
--}}

@include('dashboard.notices')

{{-- 各画面への入口は、ヘッダーのメニューバーに移した（D-167-01） --}}
@if ($blogs->isEmpty())

    {{-- ブログが1件も登録されていない場合は、ブログ登録へ誘導する（DEVELOPMENT_RULES 15章） --}}
    <p>登録されているブログがありません。</p>
    {{-- 押すと、メニューの「設定 → ブログを登録」と同じポップアップを開く（D-63-21） --}}
    <p><a href="#" data-modal-open="blog-register-modal">ブログを登録する</a></p>

@endif

