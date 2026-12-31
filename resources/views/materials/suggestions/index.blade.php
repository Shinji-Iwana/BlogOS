{{--
    AIが作った教材の案の一覧（D-30）：教材の情報の案と、新しい教材の候補

    「新しい教材の候補」のパネルは、共通の一覧パネル（partials/list/list-panel。一覧の定義は MaterialCandidateList。D-197-01）。
    候補が0件でもいつも出し、題名の行の AI（OpenAI）のアイコン「企画」から、
    教材の企画のポップアップ（AI で新しい教材の候補を探す。教材一覧と共通）を開く（D-172-02。以前は画面「AIで新しい教材の候補を探す」へのリンク）
--}}

@extends('layouts.app')

@section('content')

    <h1>教材案一覧</h1>

    <p>
        <a href="{{ route('materials.index') }}">教材一覧</a>
    </p>

    @php
        $discoveryFailed = old('_form') === 'material-discovery' && $errors->any();
    @endphp
    {{-- 「企画」のポップアップの誤りは、ポップアップの中に出す（D-128-03 と同じ） --}}
    @unless ($discoveryFailed)
        @include('partials.flash')
    @endunless

    <p class="text-muted">
        AIが調べた結果です。教材の情報の案は、写す項目を選んでから教材に写します。新しい教材の候補は、アフィリエイトのリンクを付けて登録します。
        登録するまで、教材は変わりません。
    </p>

        {{-- 教材の情報の案は、あるときだけ出す --}}
        @foreach ([\App\Enums\MaterialSuggestionType::Research] as $type)
            @php $rows = $suggestions->where('type', $type); @endphp
            @continue($rows->isEmpty())
            <section class="panel" id="{{ $type->value }}">
            @include('partials.panel-title', ['title' => $type->label() . '：' . $rows->count() . '件'])
            @php $rowPage = \App\Support\ListPage::of($rows->values(), $type->value . '_page')->fragment($type->value); @endphp
            @include('partials.list.count', ['total' => $rowPage->total()])
            <div class="list-table-scroll" data-list-scroll>
                <table class="data list-table" style="width:100%;">
                    <thead><tr><th>名前</th><th>種類</th><th>版・出版日</th><th>AIの理由</th><th>作った日時</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($rowPage as $suggestion)
                            <tr>
                                <td>
                                    {{ $suggestion->name }}
                                    @if ($suggestion->material && $type === \App\Enums\MaterialSuggestionType::Research)
                                        <br><span class="text-muted">教材：<a href="{{ route('materials.edit', ['id' => $suggestion->material->id]) }}">{{ $suggestion->material->name }}</a></span>
                                    @endif
                                    @if ($suggestion->relatedMaterial)
                                        <br><span class="text-warn">「{{ $suggestion->relatedMaterial->name }}」の新しい版 / 後継</span>
                                    @endif
                                </td>
                                <td>{{ $suggestion->kind->label() }}</td>
                                <td>{{ $suggestion->data['edition'] ?? '' }} {{ \App\Support\DisplayTime::date($suggestion->data['published_on'] ?? null) }}</td>
                                <td style="max-width:420px; white-space:pre-wrap;">{{ $suggestion->reason }}</td>
                                <td>{{ \App\Support\DisplayTime::format($suggestion->created_at) }}</td>
                                <td><a href="{{ route('materials.suggestions.show', ['id' => $suggestion->id]) }}">確認する</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6">ありません。</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $rowPage->links('partials.list.pager') }}
            @include('partials.list.fit-script')
            </section>
        @endforeach

        {{-- 新しい教材の候補：共通の一覧パネル（一覧の定義は MaterialCandidateList。D-197-01。以前は決まった列の表）。
             いつも出す（題名の行の「企画」のアイコンを押せるように。D-172-02）。以前の「確認する」のリンクは、ID のリンク --}}
        <a id="{{ \App\Enums\MaterialSuggestionType::Candidate->value }}"></a>
        @include('partials.list.list-panel', [
            'list'    => $candidateList,
            'title'   => \App\Enums\MaterialSuggestionType::Candidate->label(),
            'dbUrl'   => route('database.blogos-db.index', ['table' => 'material_suggestions']),
            'dbTitle' => '素材の提案',
            'aiModal' => 'material-discovery-modal',
            'aiTitle' => '企画',
        ])

    {{-- 教材の「企画」のポップアップ（AI のモード。教材一覧と共通の部品）。ironman のパネルの切り抜きに閉じ込められないよう、パネルの外に置く --}}
    @include('materials.partials.discovery-modal', ['discoverySelected' => 0])

@endsection
