{{--
    XServer情報の「バックアップ」の表の、ファイルの種類のアイコン（D-224-01。server/partials/backup-row から）。色は文字の色（currentColor）。
    WordPress の DB：DB の形＋WordPress の印。BlogOS の DB：DB の形＋アークリアクターの印。WordPress のファイル：フォルダの形＋WordPress の印。秘密の情報：鍵の形。
    印の形は、送るボタンの名前の左のアイコン（partials/button-icon。D-121-01）を小さくしたもの。印の下の円（backup-file-badge-bg）は、背景の色で DB・フォルダの線を隠す。
    受け取る値：$backupFileKey（App\Services\BackupService::FILES のキー）
--}}
@php
    $backupCylinder = '<ellipse cx="9" cy="5" rx="7" ry="2.6"/><path d="M2 5v11c0 1.4 3.1 2.6 7 2.6M16 5v5"/><path d="M2 10.5c0 1.4 3.1 2.6 7 2.6s7-1.2 7-2.6"/>';
    $backupFolder = '<path d="M2 6.5V17a1.5 1.5 0 0 0 1.5 1.5H12M2 6.5V5A1.5 1.5 0 0 1 3.5 3.5h4l2 2h7A1.5 1.5 0 0 1 18 7v3"/><path d="M2 8.5h16"/>';
    $backupWordPress = '<g transform="translate(17.5 17.5)"><circle r="5.4" class="backup-file-badge-bg"/><circle r="4.6"/><path d="M-3 -1.4l1.7 4.4 1.2-3 1.2 3 1.6-4.4" stroke-width="1"/></g>';
    $backupReactor = '<g transform="translate(17.5 17.5)"><circle r="5.4" class="backup-file-badge-bg"/><circle r="4.6"/><circle r="2.9" stroke-dasharray="1.3 .9" stroke-width="1.2"/><circle r=".9" fill="currentColor"/></g>';
    $backupLock = '<rect x="5" y="10.5" width="14" height="10" rx="1.6"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/><circle cx="12" cy="15" r="1.4" fill="currentColor"/><path d="M12 16.4v2"/>';
    $backupIconShapes = [
        'wordpress_db' => $backupCylinder . $backupWordPress,
        'blogos_db'    => $backupCylinder . $backupReactor,
        'wp_content'   => $backupFolder . $backupWordPress,
        'secrets'      => $backupLock,
    ];
@endphp
<svg class="backup-file-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">{!! $backupIconShapes[$backupFileKey] ?? $backupFolder !!}</svg>
