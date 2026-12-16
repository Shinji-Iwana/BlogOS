{{-- 投稿詳細・固定ページ詳細の「紹介している教材」パネルの、一覧の下の部分（最新の見直しと、AIで教材を見直すフォーム。D-193-01） --}}
    <p>
        @if ($materialReview)
            最新の見直し：{{ \App\Support\DisplayTime::format($materialReview->created_at) }}（{{ $materialReview->status->value === 'pending' ? '確認待ち' : '確認済み' }}）
            / <a href="{{ route('materials.reviews.index') }}">記事の教材の見直し</a>
        @else
            <a href="{{ route('materials.reviews.index') }}">記事の教材の見直し</a>
        @endif
    </p>
    <form method="POST" action="{{ route('materials.reviews.run') }}">
        @csrf
        @include('partials.selected-blog-field')
        <input type="hidden" name="target" value="{{ $type }}:{{ $article->id }}">
        AIで教材を見直す：
        <label><input type="radio" name="execution_method" value="manual" checked> 手動実行</label>
        <label><input type="radio" name="execution_method" value="api"> API実行（標準のモデル・料金がかかります）</label>
        <button type="submit" class="btn-secondary">@include('partials.button-icon', ['to' => 'blogos'])見直す</button>
    </form>
