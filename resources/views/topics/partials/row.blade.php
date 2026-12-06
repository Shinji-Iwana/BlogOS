{{-- 記事の企画の、記事の案の1行（$suggestion。子カテゴリの案は、子カテゴリ案一覧で扱う。D-155-03） --}}
<tr>
    <td>{{ $suggestion->category?->name }}</td>
    <td style="max-width:460px;">
        {{ $suggestion->title }}
        <br><span class="text-muted">
            キーワード：{{ $suggestion->main_keyword ?? '-' }}
            @if ($suggestion->article_type) / {{ $types['types'][$suggestion->article_type] ?? $suggestion->article_type }}{{ $suggestion->article_subtype ? '（' . ($types['subtypes'][$suggestion->article_subtype] ?? $suggestion->article_subtype) . '）' : '' }}@endif
            @if ($suggestion->roadmap_step)・ステップ：{{ $suggestion->roadmap_step }}@endif
        </span>
        @if ($suggestion->search_intent)<br><span class="text-muted">検索意図：{{ $suggestion->search_intent }}</span>@endif
        {{-- 収益記事の案：比べる教材と、収益記事へのリンクを置く集客記事（D-83-04） --}}
        @if ($suggestion->article_type === 'revenue')
            @php
                $materials = \App\Models\Material::whereIn('id', (array) $suggestion->material_ids)->get(['id', 'name', 'kind'])->sortBy(fn ($m) => array_search($m->id, (array) $suggestion->material_ids));
                $linkPosts = \App\Models\Post::whereIn('id', (array) $suggestion->link_post_ids)->get(['id', 'title_raw'])->sortBy(fn ($p) => array_search($p->id, (array) $suggestion->link_post_ids));
            @endphp
            <br><span class="text-muted">比べる教材：</span>
            @forelse ($materials as $material)
                <a href="{{ route('materials.edit', ['id' => $material->id]) }}">{{ $material->name }}</a>@if (! $loop->last)、@endif
            @empty
                <span class="text-error">なし（先に教材を登録・調査してください）</span>
            @endforelse
            <br><span class="text-muted">リンクを置く集客記事：</span>
            @forelse ($linkPosts as $post)
                <a href="{{ route('articles.show', ['type' => 'posts', 'id' => $post->id]) }}">{{ $post->title_raw }}</a>@if (! $loop->last)、@endif
            @empty
                なし
            @endforelse
        @endif
    </td>
    <td>{{ \App\Models\TopicSuggestion::PRIORITIES[$suggestion->priority] ?? '-' }}</td>
    <td style="max-width:320px;">
        {{ $suggestion->reason }}
        @if ($suggestion->duplicate_note)<br><span class="text-error">重複の可能性：{{ $suggestion->duplicate_note }}</span>@endif
        @foreach ((array) $suggestion->sources as $url)<br><a href="{{ $url }}" target="_blank" rel="noopener noreferrer" style="font-size:90%;">{{ $url }}</a>@endforeach
    </td>
    <td style="white-space:nowrap;">
        @foreach (['accept' => '採用', 'reject' => '見送り'] as $action => $label)
            <form method="POST" action="{{ route('topics.review', ['id' => $suggestion->id]) }}" style="display:inline;">
                @csrf
                @include('partials.selected-blog-field')
                <input type="hidden" name="action" value="{{ $action }}">
                <button type="submit" @class(['btn-secondary' => $action === 'reject'])>@include('partials.button-icon', ['to' => 'blogos']){{ $label }}</button>
            </form>
        @endforeach
        <br><a href="{{ route('ai.generations.create', \App\Support\TopicLinks::newArticle($suggestion)) }}">この案で新規記事を作る</a>
    </td>
</tr>
