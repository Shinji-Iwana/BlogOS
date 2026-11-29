{{--
    取り込んだWordPressのデータの入口：WordPress由来のテーブルの一覧（WordPress の処理。URL は /wordpress/records。D-136-01）
--}}

@extends('layouts.app')

@section('content')

    <h1>取り込んだWordPressのデータ</h1>

    <p>
        <a href="{{ route('wordpress.sync-runs.index') }}">WordPressとの同期履歴</a>
    </p>

    <table class="data">
        <thead>
            <tr>
                <th>データ</th>
                <th>件数</th>
                <th>うちWordPress側で削除済み</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($counts as $table => $count)
                <tr>
                    <td><a href="{{ route('wordpress.records.index', ['table' => $table]) }}">{{ $count['label'] }}</a>（{{ $table }}）</td>
                    <td>{{ $count['total'] }}</td>
                    <td>{{ $count['deleted'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

@endsection
