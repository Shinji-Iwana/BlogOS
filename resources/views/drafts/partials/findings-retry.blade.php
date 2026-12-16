{{-- 編集案の画面の「指摘と対応」パネルの、一覧の下の部分（未解消・一部解消の指摘があるときの、もう一度改修する案内。D-47・D-194-05） --}}
    @if ($revisionFindings->whereIn('check_status', ['unresolved', 'partial'])->isNotEmpty() && $editable)
        <p>未解消・一部解消の指摘は、<a href="{{ route('ai.generations.create', ['mode' => 'revision', 'target' => 'drafts:' . $draft->id]) }}">もう一度AIで改修案を作る</a>と、改修後の評価の指摘として引き継がれます。</p>
    @endif
