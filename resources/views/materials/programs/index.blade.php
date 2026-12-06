{{--
    アフィリエイトのプログラム（提携先の広告）の一覧と状態（D-33-08）

    一覧は表示するだけ（D-160-01。以前は、行ごとに名前・教材の種類・状態・メモを書き換えて「保存」した）。カテゴリ一覧と同じ形。
    条件パネル・一覧パネルの表は、表示項目の設定で決める（一覧の定義は App\Support\ListSettings\Definitions\AffiliateProgramList。D-153。docs/BLOGOS_UI.md 3-9）。
    ID から、詳細（/materials/programs/{id}）を開く。更新は、詳細の「詳細」パネルの編集のアイコン（アフィリエイト提携先のポップアップの編集のモード）から。
    一覧のパネルの題名の行の右端は、新規（＋。メニューの「設定 → アフィリエイト提携先を登録」と同じポップアップ）→ DB（BlogOS の DB の affiliate_programs の一覧）→ 設定（歯車）。
    提携中でないプログラムで、記事にリンクが残っている行は赤（一覧の上の「提携中でないプログラムのリンクがある記事」と同じ条件）。
--}}

@extends('layouts.app')

@section('content')

    <h1>アフィリエイト提携先一覧</h1>

    <p>
        <a href="{{ route('materials.index') }}">教材一覧</a>
    </p>

    @include('partials.flash')

    <p class="text-muted">
        ASP（もしもアフィリエイトなど）で提携している広告と、その状態です。状態が「申請中・否認・提携終了」のプログラムのリンクは、記事で紹介に使いません（AIの教材の候補から外します）。
        「未確認」は、記事のリンクから自動で登録したもので、今の記事を止めないよう使える扱いにしています。ASP の管理画面で状態を確かめて、直してください。
        まだ記事で使っていないプログラムは、一覧の新規（＋）のアイコン、またはメニューの「設定 → <a href="#" data-modal-open="affiliate-program-modal">アフィリエイト提携先を登録</a>」で登録できます。
        名前・教材の種類・状態・メモを直すときは、ID から詳細を開いて、編集のアイコンを押してください。
    </p>

    <form method="POST" action="{{ route('materials.programs.register') }}" style="margin-bottom:8px;">
        @csrf
        @include('partials.selected-blog-field')
        <button class="btn-secondary" type="submit">@include('partials.button-icon', ['to' => 'blogos'])記事のリンクから、未登録のプログラムを登録する</button>
    </form>

    <form method="POST" action="{{ route('materials.programs.check') }}" style="margin-bottom:8px;">
        @csrf
        @include('partials.selected-blog-field')
        <button class="btn-secondary" type="submit">@include('partials.button-icon', ['to' => 'blogos'])リンクを今すぐ確かめる</button>
        <span class="text-muted">（毎週月曜に自動で確かめます。記事で使っているプログラムごとにリンクを1本だけ開き、提携が終わっていないかを見ます。状態は自動では変えません）</span>
    </form>

    @php $suspects = $programs->filter(fn ($program) => $program->isUsable() && $program->check_result === \App\Enums\AffiliateLinkCheckResult::Suspect); @endphp
    @if ($suspects->isNotEmpty())
        <section class="panel">
        <h2 class="text-error">提携終了の疑いがあるプログラム</h2>
        <p class="text-muted">ASP の管理画面（もしもならプロモーション検索・提携中のプロモーション）で確かめ、終わっていたら状態を「提携終了」にしてください。</p>
        <ul>
            @foreach ($suspects as $program)
                <li><a href="{{ route('materials.programs.show', ['id' => $program->id]) }}">{{ $program->name }}</a>：{{ $program->check_detail }}（{{ \App\Support\DisplayTime::format($program->checked_at) }}）</li>
            @endforeach
        </ul>
        </section>
    @endif

    @php
        $problems = $programs->filter(fn ($program) => ! $program->isUsable() && ! empty($usage[$program->program_key]));
        $unregistered = array_diff(array_keys($usage), $programs->keys()->all());
    @endphp

    @if ($problems->isNotEmpty())
        <section class="panel">
        <h2 class="text-error">提携中でないプログラムのリンクがある記事</h2>
        <p class="text-muted">リンクが無効になっている、または報酬が発生しない可能性があります。記事の改修で、別の教材に差し替えるか、紹介をやめてください（記事の教材の見直しでも、差し替えの対象として扱います）。</p>
        @foreach ($problems as $program)
            <details>
                <summary><a href="{{ route('materials.programs.show', ['id' => $program->id]) }}">{{ $program->name }}</a>（{{ $program->status->label() }}）：{{ count($usage[$program->program_key]) }}件の記事</summary>
                <ul>
                    @foreach ($usage[$program->program_key] as $article)
                        <li><a href="{{ route('articles.show', ['type' => $article instanceof \App\Models\Post ? 'posts' : 'pages', 'id' => $article->id]) }}">{{ $article->title_raw }}</a></li>
                    @endforeach
                </ul>
            </details>
        @endforeach
        </section>
    @endif

    @if ($unregistered !== [])
        <p class="text-warn">記事のリンクに、未登録のプログラムがあります：{{ implode('、', $unregistered) }}。上のボタンで登録してください。</p>
    @endif

    {{-- 条件パネル：検索可にした項目だけ（D-153-06） --}}
    @include('partials.list.filter-panel', ['list' => $list])

    {{-- 一覧のパネル（表示するだけ。ID から詳細を開き、更新は詳細の編集のアイコンから。D-160-01）。題名の行の右端は、新規（＋。アフィリエイト提携先のポップアップを新規のモードで開く）→ DB → 設定（歯車） --}}
    @include('partials.list.list-panel', [
        'list'        => $list,
        'createModal' => 'affiliate-program-modal',
        'dbUrl'       => route('database.blogos-db.index', ['table' => 'affiliate_programs']),
        'dbTitle'     => 'アフィリエイトのプログラム一覧',
    ])

@endsection
