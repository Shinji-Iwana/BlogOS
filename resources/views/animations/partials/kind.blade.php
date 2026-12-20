{{--
    見比べる画面のカードの下：種類の名前（押すと、秒数の表が開く）と説明（D-198）
    受け取る値：$name・$description・$labels（表の見出し）・$values（表の値。null の行は出さない）
--}}
<details>
    <summary class="animation-kind-name"><strong>{{ $name }}</strong></summary>
    <table class="data animation-kind">
        <tbody>
            @foreach ($labels as $index => $label)
                @if ($values[$index] !== null)
                    <tr><th>{{ $label }}</th><td>{{ $values[$index] }}</td></tr>
                @endif
            @endforeach
        </tbody>
    </table>
</details>
<p class="animation-kind-note text-muted">{{ $description }}</p>
@once
    <style>
        .animation-kind-name { margin: 10px 0 6px; text-align: center; line-height: 1.6; cursor: pointer; }
        .animation-kind { width: 100%; table-layout: fixed; margin-top: 6px; font-size: 13px; }
        .animation-kind th { width: 5em; white-space: nowrap; }
        .animation-kind-note { margin: 0; text-align: center; font-size: 14px; }
    </style>
@endonce
