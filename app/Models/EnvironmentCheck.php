<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * サーバー環境の点検の結果（D-88）。対象ごとに最新の1行
 */
class EnvironmentCheck extends Model
{
    public const SECURITY = 'security';

    public const SUPPORT = 'support';

    public const OK = 'ok';

    public const INFO = 'info';

    public const UNKNOWN = 'unknown';

    public const LEVEL_LABELS = [
        self::SECURITY => 'すぐ対応',
        self::SUPPORT  => '計画して対応',
        self::OK       => '問題なし',
        self::INFO     => '参考',
        self::UNKNOWN  => '読み取れない',
    ];

    // 画面の並び
    public const TARGETS = ['php_web', 'php_cli', 'packages', 'laravel', 'database'];

    /**
     * 画面（XServer情報の環境点検の表）に出す、対象の短い名前と「?」の説明（D-222-06）。保存する名前（label）は今までどおり
     */
    public const TARGET_NAMES = [
        'php_web'  => ['PHP（Web 側）', 'BlogOS の画面・WordPress'],
        'php_cli'  => ['PHP（コマンド側）', '定期実行・キュー'],
        'packages' => ['BlogOS の部品', 'Laravel など'],
        'laravel'  => ['Laravel', 'BlogOS の土台'],
        'database' => ['DB', 'MySQL・MariaDB'],
    ];

    protected $fillable = ['target', 'label', 'current_version', 'latest_version', 'support_until', 'level', 'message', 'details', 'checked_at'];

    protected function casts(): array
    {
        return ['support_until' => 'date', 'details' => 'array', 'checked_at' => 'datetime'];
    }

    public function levelLabel(): string
    {
        return self::LEVEL_LABELS[$this->level] ?? $this->level;
    }
}
