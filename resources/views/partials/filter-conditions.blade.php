{{--
    一覧の「絞り込み条件」（D-145-01・D-146-01。docs/BLOGOS_UI.md 3-8）。一覧のパネルの一番上（題名の行の下、表示件数の行の上）に置く。
    「絞り込み条件」の文言と、絞り込んだ項目名と値の2列の表を出す。条件がなければ何も出さない。
    受け取る値：$conditions（項目名 => 値。上から並べる順）
--}}
@if (! empty($conditions))
    <p>絞り込み条件</p>
    <table class="data detail-table filter-conditions">
        @foreach ($conditions as $name => $value)
            <tr><th>{{ $name }}</th><td>{{ $value }}</td></tr>
        @endforeach
    </table>
@endif
