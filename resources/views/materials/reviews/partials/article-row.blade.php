{{-- 記事の教材の見直しの「見直しが必要な記事」の表の1行（partials/list/sortable-table から。D-193-06）。$row は MaterialReviewController の1件（key：posts:ID・pages:ID、article、items：教材と理由）。$pending は確認待ちの結果がある記事 --}}
@php $type = \App\Http\Controllers\Materials\MaterialReviewController::articleType($row['article']); @endphp
<td data-label="記事"><a href="{{ route('articles.show', ['type' => $type, 'id' => $row['article']->id]) }}">{{ $row['article']->title_raw }}</a></td>
<td data-label="教材と理由">
    @foreach ($row['items'] as $item)
        <div>{{ $item['material']?->name }}：<span class="text-warn">{{ $item['reason'] }}</span></div>
    @endforeach
</td>
<td data-label="操作" style="white-space:nowrap;">
    @if (isset($pending[$type][$row['article']->id]))
        <span class="text-muted">確認待ちの結果あり</span><br>
    @endif
    <button type="button" onclick="document.getElementById('review-target').value = '{{ $row['key'] }}'; document.getElementById('review-run-form').submit();">AIで見直す</button>
    <form method="POST" action="{{ route('materials.reviews.mark') }}" style="display:inline;">
        @csrf
        @include('partials.selected-blog-field')
        <input type="hidden" name="target" value="{{ $row['key'] }}">
        <button class="btn-secondary" type="submit">@include('partials.button-icon', ['to' => 'blogos'])このままでよい</button>
    </form>
</td>
