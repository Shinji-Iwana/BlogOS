{{--
    ブログ一覧（ブログの処理。URL は /blogs。以前は DB確認画面の /database/blog-list。D-136-01）

    blogs の保存内容を表示する。サイト名などWordPressの設定は blog_settings にあり、詳細画面で表示する。
--}}

@extends('layouts.app')

@section('content')

    <h1>ブログ一覧</h1>


    <p>登録件数：{{ $total }}件</p>

    {{-- 一覧のパネル（表示件数の行・表・ページ送りをパネルの中に置く。D-142-01。BLOGOS_UI 3-8） --}}
    <section class="panel">
    @include('partials.panel-title', ['title' => '一覧'])
    @include('partials.history-count', ['paginator' => $blogs, 'order' => '登録の順'])
    <div style="overflow-x:auto;">
        <table class="data">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>表示名</th>
                    <th>ホームURL</th>
                    <th>品質基準</th>
                    <th>選択中</th>
                    <th>アーカイブ</th>
                    <th>登録日時</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($blogs as $blog)
                    <tr>
                        <td><a href="{{ route('blogs.show', $blog->id) }}">{{ $blog->id }}</a></td>
                        <td>{{ $blog->display_name }}</td>
                        <td><a href="{{ $blog->home }}" target="_blank" rel="noopener">{{ $blog->home }}</a></td>
                        <td>{{ $blog->quality_profile ?? '（未設定）' }}</td>
                        <td>{{ $blog->is_selected ? '○' : '' }}</td>
                        <td>{{ \App\Support\DisplayTime::format($blog->archived_at) }}</td>
                        <td>{{ \App\Support\DisplayTime::format($blog->created_at) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">登録されているブログがありません。</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $blogs->links() }}
    </section>

@endsection
