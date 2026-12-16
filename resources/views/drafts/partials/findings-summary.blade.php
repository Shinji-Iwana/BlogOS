{{-- 編集案の画面の「指摘と対応」パネルの、一覧の上の部分（説明・観点ごとの適合度・解消の件数。D-47・D-194-05）。$findingBefore・$findingAfter・$checked は drafts/edit で決める --}}
    <p class="text-muted">
        記事改修に渡した指摘（番号付き）と、改修での対応、改修後の品質診断での確認です。
        @if ($checked->isEmpty() && $editable)
            改修の結果は、<a href="{{ route('ai.generations.create', ['mode' => 'quality_diagnosis', 'target' => 'drafts:' . $draft->id]) }}">AIで品質診断する</a>と確かめられます（指摘ごとに、解消したかを判定します）。
        @endif
    </p>
    {{-- 観点ごとの適合度：品質評価の詳細の「観点ごとの適合度」と同じく、観点を行に、改修前・改修後の適合度をバーと割合で出す。
         列の見出しに、それぞれの評価の点数（評価の画面へのリンク）を出す --}}
    @if ($findingBefore || $findingAfter)
        <div style="overflow-x:auto;">
            <table class="data" style="margin-bottom:8px;">
                <thead>
                    <tr>
                        <th>観点</th>
                        @foreach (['改修前' => $findingBefore, '改修後' => $findingAfter] as $name => $evaluation)
                            <th>
                                適合度：{{ $name }}（@if ($evaluation)<a href="{{ route('evaluations.show', ['id' => $evaluation->id]) }}">{{ $evaluation->score !== null ? number_format($evaluation->score, 1) . '点' : '-' }}</a>@else未評価@endif）
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($qualityStandard->axes as $axisKey => $axis)
                        @php
                            $axisBefore = isset($findingBefore?->axis_scores[$axisKey]) ? (float) $findingBefore->axis_scores[$axisKey] : null;
                            $axisAfter = isset($findingAfter?->axis_scores[$axisKey]) ? (float) $findingAfter->axis_scores[$axisKey] : null;
                        @endphp
                        @continue($axisBefore === null && $axisAfter === null)
                        <tr>
                            <td title="{{ $axis['description'] }}">{{ $axis['label'] }}</td>
                            <td style="white-space:nowrap;">@include('quality.evaluations.axis-bar', ['value' => $axisBefore])</td>
                            <td style="white-space:nowrap;">@include('quality.evaluations.axis-bar', ['value' => $axisAfter])</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <p>
        解消 {{ $revisionFindings->where('check_status', 'resolved')->count() }}件 / 一部解消 {{ $revisionFindings->where('check_status', 'partial')->count() }}件 / 未解消 {{ $revisionFindings->where('check_status', 'unresolved')->count() }}件
        / 未確認 {{ $revisionFindings->whereNull('check_status')->count() }}件（全 {{ $revisionFindings->count() }}件）
    </p>
