{{-- 投稿詳細・固定ページ詳細の「品質評価」パネルの、一覧の上の部分（人が確定した最新の評価と、AI・人の評価のリンク。D-193-01） --}}
    @php
        $targetKey = ($isPost ? 'posts:' : 'pages:') . $article->id;
        $confirmed = $evaluations->firstWhere('is_confirmed', true);
    @endphp
    <p>
        人が確定した最新の評価：
        @if ($confirmed)
            <a href="{{ route('evaluations.show', ['id' => $confirmed->id]) }}"><strong>{{ number_format($confirmed->score, 1) }}点</strong></a>
            / {{ \App\Services\Quality\ScoreCalculator::verdict($confirmed->score, $confirmed->required_conditions_passed) }}
            （{{ \App\Support\DisplayTime::format($confirmed->confirmed_at, \App\Support\DisplayTime::DATE) }}）
        @else
            なし
        @endif
    </p>
    <p>
        <a href="{{ route('ai.generations.create', ['mode' => 'quality_diagnosis', 'target' => $targetKey]) }}">AIで品質診断する</a>
        / <a href="{{ route('evaluations.create', ['target' => $targetKey]) }}">人が評価する</a>
        / <a href="{{ route('ai.generations.create', ['mode' => 'revision', 'target' => $targetKey]) }}">AIで改修案を作る</a>
        / <a href="{{ route('ai.generations.create', ['mode' => 'seo_analysis', 'target' => $targetKey]) }}">AIでSEO分析する</a>
        / <a href="{{ route('ai.generations.create', ['mode' => 'management_suggestion', 'target' => $targetKey]) }}">AIで管理情報の案を作る</a>
    </p>
