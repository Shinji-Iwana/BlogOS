{{--
    記事の教材の見直し（D-30）：見直しが必要な記事と、AIの見直しの結果の確認
--}}

@extends('layouts.app')

@section('content')

    <h1>記事の教材の見直し</h1>

    <p>
        <a href="{{ route('materials.index') }}">教材一覧</a>
        / <a href="{{ route('ai.batches.create', ['mode' => 'material_review']) }}">AIでまとめて見直す</a>
    </p>

    @include('partials.flash')

    <p class="text-muted">
        教材を「使わない」にした・新しい版を登録した・教材の情報を更新した・記事が更新された記事は、紹介している教材が今のままでよいか見直します。
        AIの見直しの結果を確認したら「確認した」を押してください。教材の差し替え・削除は、記事の改修で行います（記事は自動では変わりません）。
    </p>

    <section class="panel">
    <h2>AIの見直しの結果（確認待ち）：{{ $reviews->count() }}件</h2>
    @forelse ($reviews as $review)
        @php $article = $review->article(); @endphp
        <fieldset style="max-width:900px; margin-bottom:12px;">
            <legend>
                @if ($article)
                    <a href="{{ route('articles.show', ['type' => $review->post_id ? 'posts' : 'pages', 'id' => $article->id]) }}">{{ $article->title_raw }}</a>
                @endif
                （<a href="{{ route('ai.generations.show', ['id' => $review->ai_generation_id]) }}">AI実行記録 #{{ $review->ai_generation_id }}</a>）
            </legend>
            @if ($review->summary)<p>{{ $review->summary }}</p>@endif
            <ul>
                @foreach ((array) ($review->result['current'] ?? []) as $item)
                    <li>
                        <strong>{{ ['keep' => 'このまま', 'replace' => '差し替え', 'remove' => '外す'][$item['judgment']] ?? $item['judgment'] }}</strong>：
                        {{ $materialNames[$item['material_id']] ?? "#{$item['material_id']}" }}
                        @if ($item['replace_with']) → {{ $materialNames[$item['replace_with']] ?? "#{$item['replace_with']}" }}@endif
                        @if ($item['reason'])<br><span class="text-muted">{{ $item['reason'] }}</span>@endif
                    </li>
                @endforeach
                @foreach ((array) ($review->result['additions'] ?? []) as $item)
                    <li>
                        <strong>追加</strong>：{{ $materialNames[$item['material_id']] ?? "#{$item['material_id']}" }}
                        @if ($item['reason'])<br><span class="text-muted">{{ $item['reason'] }}</span>@endif
                    </li>
                @endforeach
                @if (empty($review->result['current']) && empty($review->result['additions']))
                    <li>教材は紹介しない判断です。</li>
                @endif
            </ul>
            <form method="POST" action="{{ route('materials.reviews.confirm', ['id' => $review->id]) }}" style="display:inline;">
                @csrf
                @include('partials.selected-blog-field')
                <button type="submit">@include('partials.button-icon', ['to' => 'blogos'])確認した</button>
            </form>
            <form method="POST" action="{{ route('materials.reviews.reject', ['id' => $review->id]) }}" style="display:inline;">
                @csrf
                @include('partials.selected-blog-field')
                <button class="btn-secondary" type="submit">@include('partials.button-icon', ['to' => 'blogos'])不採用にする</button>
            </form>
        </fieldset>
    @empty
        <p>確認待ちの結果はありません。</p>
    @endforelse
    </section>

    <section class="panel">
    <h2>見直しが必要な記事</h2>
    @if ($articles->rows()->total() > 0)
        <form method="POST" action="{{ route('materials.reviews.run') }}" id="review-run-form">
            @csrf
            @include('partials.selected-blog-field')
            <input type="hidden" name="target" id="review-target">
            <fieldset style="max-width:800px;">
                <legend>「AIで見直す」の実行方式</legend>
                @include('materials.partials.method', ['prefix' => 'review'])
            </fieldset>
        </form>
    @endif
    @include('partials.list.sortable-table', [
        'list'    => $articles,
        'columns' => [['heading' => '記事', 'key' => 'title'], ['heading' => '教材と理由', 'key' => 'materials'], ['heading' => '操作', 'class' => 'list-col-actions']],
        'row'     => 'materials.reviews.partials.article-row',
        'rowWith' => ['pending' => $pending],
        'empty'   => '見直しが必要な記事はありません。',
    ])
    </section>

@endsection
