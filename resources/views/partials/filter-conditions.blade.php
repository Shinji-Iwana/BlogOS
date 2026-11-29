{{--
    一覧の「絞り込み条件」（D-145-01・D-146-01・D-147-01。docs/BLOGOS_UI.md 3-8）。一覧のパネルの一番上（題名の行の下、表示件数の行の上）に置く。
    「絞り込み条件」の文言と、絞り込んだ項目名・値・「解除」ボタンの3列の表を出す。条件がなければ何も出さない。
    「解除」は、その条件だけを外した一覧を開く（ほかの条件は残す。ページは1ページ目に戻す）。ボタンの見た目は「絞り込む」と同じ（btn-secondary）。
    外せない条件（例：選択中のブログで絞ること）は、ボタンを出さない。
    受け取る値：$conditions（項目名 => 値の文字、または ['value' => 値の文字, 'clear' => その条件を外した一覧の URL]。上から並べる順）
--}}
@if (! empty($conditions))
    <p>絞り込み条件</p>
    <table class="data detail-table filter-conditions">
        @foreach ($conditions as $name => $condition)
            @php
                $value = is_array($condition) ? $condition['value'] : $condition;
                $clear = is_array($condition) ? ($condition['clear'] ?? null) : null;
                // 外した一覧へは GET のフォームで移る（URL の条件は hidden で送る）
                $clearAction = $clear !== null ? strtok($clear, '?') : null;
                $clearQuery = [];
                if ($clear !== null) {
                    parse_str((string) parse_url($clear, PHP_URL_QUERY), $clearQuery);
                }
            @endphp
            <tr><th>{{ $name }}</th><td>{{ $value }}</td><td class="filter-clear">@if ($clear !== null)<form method="GET" action="{{ $clearAction }}">@foreach ($clearQuery as $key => $item)@if (is_scalar($item))<input type="hidden" name="{{ $key }}" value="{{ $item }}">@endif @endforeach<button type="submit" class="btn-secondary">解除</button></form>@endif</td></tr>
        @endforeach
    </table>
@endif
