{{--
    AI稼働状況：○○：詳細仕様（実行元の詳細仕様。D-169-01）

    「詳細」パネルに、項目と値の2列の表で出す（App\Support\AiCrewCatalog）。
    ・実行モード・どこから実行するか（役の詳細の「実行元」と同じ）
    ・テンプレートを使う実行モード：テンプレート（ファイル名・バージョン）・品質基準のファイル・役割の文（指示文の先頭の1文）は、
      開いたときにファイルから読む。テンプレートの中身は、折りたたみを開いて見る。
      続けて指示していること・今の問題・改修の案（役割・中身）・優先は、AI への指示の見直し（2026-12-09）の内容（改修の案はまだ決めていない）
    ・テンプレートを使わない実行元：役割の指示・補足
--}}

@extends('layouts.app')

@section('content')

    <h1>AI稼働状況：{{ $crew['doing'] }}：詳細仕様</h1>

    <p>
        <a href="{{ route('ai.crew.index') }}">AI稼働状況</a>
        / <a href="{{ route('ai.crew.show', ['member' => $crew['key']]) }}">AI稼働状況：{{ $crew['doing'] }}</a>
    </p>

    <section class="panel">
        @include('partials.panel-title', ['title' => '詳細'])
        <table class="data detail-table">
            <tr><th>役</th><td>{{ $crew['label'] }}（{{ $crew['code'] }}）</td></tr>
            <tr><th>実行モード</th><td>{{ $source['label'] }}</td></tr>
            <tr><th>どこから実行するか</th><td>{{ $source['from'] }}</td></tr>
            @if ($source['template'])
                <tr><th>テンプレート</th><td>{{ $source['template']['file'] }}（バージョン {{ $source['template']['version'] }}）</td></tr>
                <tr><th>品質基準のファイル</th><td>{{ $source['template']['quality_files'] !== [] ? implode(' / ', $source['template']['quality_files']) : 'なし' }}</td></tr>
                <tr><th>役割の文（先頭）</th><td>{{ $source['template']['role'] }}</td></tr>
                <tr><th>続けて指示していること</th><td>{{ $source['instructs'] }}</td></tr>
                <tr><th>今の問題 @include('partials.tip', ['tip' => 'AI への指示の見直し（2026-12-09）で、テンプレートと品質基準を読み、本番の DB を読むだけで確かめた内容です。'])</th><td>{{ $source['problem'] }}</td></tr>
                <tr><th>改修の案（役割） @include('partials.tip', ['tip' => 'AI への指示の見直し（2026-12-09）の案です。まだ決めていないため、テンプレートは変えていません。'])</th><td>{{ $source['proposal_role'] }}</td></tr>
                <tr><th>改修の案（中身）</th><td>{{ $source['proposal_body'] }}</td></tr>
                <tr><th>優先</th><td>{{ $source['priority'] }}</td></tr>
                <tr>
                    <th>テンプレートの中身</th>
                    <td>
                        <details class="crew-template">
                            <summary>{{ basename($source['template']['file']) }} を開く</summary>
                            <pre class="mono crew-template-body">{{ $source['template']['content'] }}</pre>
                        </details>
                    </td>
                </tr>
            @else
                <tr><th>テンプレート</th><td>なし（テンプレートを使わない）</td></tr>
                <tr><th>役割の指示</th><td>{{ $source['role'] }}</td></tr>
                <tr><th>補足</th><td>{{ $source['note'] }}</td></tr>
            @endif
        </table>
    </section>

@endsection
