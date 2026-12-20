{{--
    見比べる画面のカードの中の、右パネルの中に開く画面の見本（一覧・詳細。D-198）。中身は見本の値（DB のデータは使わない）
    受け取る値：$fixed（決まった設定）・$screen・$kind・$page（list・detail）
--}}
@php
    $theme = app(\App\Services\ThemeService::class);
@endphp
<!DOCTYPE html>
<html lang="ja" data-anim-fixed='@json($fixed)'>
    <head>
        @section('title', $page === 'list' ? '一覧の見本' : '詳細の見本')
        @include('layouts.head')
        <style>html { overflow: hidden; }</style>
    </head>
    <body class="theme-{{ $theme->current() }}">
        <main class="site-main">
            @if ($page === 'list')
                <h1>投稿一覧</h1>
                <section class="panel list-panel">
                    @include('partials.panel-title', ['title' => '一覧'])
                    <p class="list-count">全15件</p>
                    <table class="data list-table" style="width:100%;">
                        <thead><tr><th>ID</th><th>タイトル</th><th>状態</th><th>更新日</th></tr></thead>
                        <tbody>
                            @foreach (range(1, 15) as $number)
                                <tr>
                                    <td>{{ $number }}</td>
                                    <td><a href="{{ route('animations.stage', [$screen, $kind, 'detail']) }}" @if ($number === 1) data-stage-next @endif>見本の記事 {{ $number }}</a></td>
                                    <td>公開</td>
                                    <td>2026-01-{{ sprintf('%02d', $number) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
            @else
                <h1>見本の記事 1</h1>
                <section class="panel">
                    @include('partials.panel-title', ['title' => '基本情報'])
                    <table class="data" style="width:100%;">
                        <tbody>
                            @foreach (['タイトル' => '見本の記事 1', '状態' => '公開', 'カテゴリー' => '見本', 'タグ' => '見本', '公開日' => '2026-01-01', '更新日' => '2026-01-01'] as $label => $value)
                                <tr><th>{{ $label }}</th><td>{{ $value }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
                <section class="panel">
                    @include('partials.panel-title', ['title' => '本文'])
                    @foreach (range(1, 6) as $number)
                        <p>ここに記事の本文が入ります。これは、画面を移るときの動きを見比べるための見本です。</p>
                    @endforeach
                </section>
            @endif
        </main>
    </body>
</html>
