{{--
    アップロードのアイコン（雲と、下から雲に入る上向きの矢印。BlogOS で用意した形。D-174-02）。
    ほかの操作のアイコン（panel-title の新規・編集など）と同じ、線だけの形（stroke-width 2・丸い端）で、色は文字の色（currentColor）。
    受け取る値：$uploadIconSize（任意。幅と高さの px。省略時は 16）
--}}
<svg viewBox="0 0 24 24" width="{{ $uploadIconSize ?? 16 }}" height="{{ $uploadIconSize ?? 16 }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.5 18H7a4 4 0 0 1-.9-7.9A6 6 0 0 1 17.6 9.1 4.5 4.5 0 0 1 17 18h-2.5"/><path d="M12 21v-9"/><path d="m8.5 15.5 3.5-3.5 3.5 3.5"/></svg>
