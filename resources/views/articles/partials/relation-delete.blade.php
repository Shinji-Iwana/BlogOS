{{-- 投稿詳細・固定ページ詳細の「記事同士の関係」の一覧の、行ごとの削除のボタン（$row->__id は関係の ID。D-193-01） --}}
<form method="POST" action="{{ route('articles.relations.destroy', ['type' => $type, 'id' => $article->id, 'relationId' => $row->__id]) }}" style="display:inline;">
    @csrf
    @method('DELETE')
    @include('partials.selected-blog-field')
    <button type="submit">@include('partials.button-icon', ['to' => 'blogos'])削除</button>
</form>
