{{--
    有効・無効のトグルボタン（ポップアップの「有効」。D-219-01。docs/BLOGOS_UI.md 4-3）。
    中身はチェックボックス（送る値・有効のチェックで設定を押せる・押せないにする動き data-enable-switch は、チェックのときと同じ）。
    ボタンの中に「有効」「無効」を出す（有効はつまみが右、無効はつまみが左）。隣に「有効」の文字は出さない。
    受け取る値：$toggle（配列。呼び出し元の変数と混ざらないよう、1つにまとめて渡す。全て任意）
      name（送る名前。なければ送らない）、value（送る値。省略時は 1。noValue が true なら value を付けない）、
      checked（有効か）、disabled（押せないか）、switch（data-enable-switch の名前）、
      note（隣に出す文。例：ブログごとに決めるもののブログの名前）、label（読み上げの名前。省略時は「有効」）
--}}
<label class="toggle"><input type="checkbox" class="toggle-input" role="switch" aria-label="{{ $toggle['label'] ?? '有効' }}"@isset($toggle['name']) name="{{ $toggle['name'] }}"@endisset{!! ($toggle['noValue'] ?? false) ? '' : ' value="' . e($toggle['value'] ?? '1') . '"' !!}@isset($toggle['switch']) data-enable-switch="{{ $toggle['switch'] }}"@endisset{{ ($toggle['checked'] ?? false) ? ' checked' : '' }}{{ ($toggle['disabled'] ?? false) ? ' disabled' : '' }}><span class="toggle-track" aria-hidden="true"><span class="toggle-on">有効</span><span class="toggle-off">無効</span><span class="toggle-knob"></span></span>@if (filled($toggle['note'] ?? null))<span class="toggle-note">{{ $toggle['note'] }}</span>@endif</label>
