{{--
    カテゴリごとのアイキャッチの一覧の行ごとの操作：「編集」（アイキャッチのポップアップを編集のモードで開く。D-186-02）。
    開くだけで何も変えないため、ボタンにアイコンは付けない。$row->__id はカテゴリの ID。
    data-used・data-used-count は、そのカテゴリの記事で多い画像（ポップアップの画像の並びの1つ目に、印を付けて出す）
--}}
@php
    $eyecatchUsedRow = $eyecatchUsed[(int) $row->__id] ?? null;
@endphp
<button type="button" class="btn-secondary" data-modal-open="eyecatch-edit-modal" data-modal-mode="{{ \App\Support\ModalMode::EDIT }}" data-eyecatch-edit="{{ $row->__id }}" data-used="{{ $eyecatchUsedRow['media_id'] ?? '' }}" data-used-count="{{ $eyecatchUsedRow['count'] ?? '' }}">編集</button>
