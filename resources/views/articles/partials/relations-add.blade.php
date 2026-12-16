{{-- 投稿詳細・固定ページ詳細の「記事同士の関係」パネルの、一覧の下の部分（関係を追加する記事を探して追加する。D-193-01） --}}
    <form method="GET" action="{{ route('articles.show', ['type' => $type, 'id' => $article->id]) }}" style="margin-top:8px;">
        関係を追加する記事を探す：
        <select name="related_type">
            <option value="posts" @selected($relatedType === 'posts')>投稿</option>
            <option value="pages" @selected($relatedType === 'pages')>固定ページ</option>
        </select>
        <input type="text" name="related_q" value="{{ $relatedQuery }}" placeholder="タイトル・スラッグ">
        <button type="submit" class="btn-secondary">探す</button>
    </form>

    @if ($relatedQuery !== '')
        @forelse ($candidates as $candidate)
            <form method="POST" action="{{ route('articles.relations.store', ['type' => $type, 'id' => $article->id]) }}" style="margin:4px 0;">
                @csrf
                @include('partials.selected-blog-field')
                <input type="hidden" name="related_type" value="{{ $relatedType }}">
                <input type="hidden" name="related_id" value="{{ $candidate->id }}">
                {{ $candidate->title_raw ?: '（タイトルなし）' }}（{{ $candidate->status }}）
                <select name="relation_type">
                    @foreach ($relationTypes as $relationType)
                        <option value="{{ $relationType->value }}">{{ $relationType->label() }}</option>
                    @endforeach
                </select>
                <input type="number" name="sort_order" value="0" min="0" style="width:60px;">
                <button type="submit" class="btn-secondary">@include('partials.button-icon', ['to' => 'blogos'])追加</button>
            </form>
        @empty
            <p>見つかりませんでした。</p>
        @endforelse
    @endif
