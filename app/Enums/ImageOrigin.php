<?php

namespace App\Enums;

/**
 * 画面「画像」の条件「出どころ」（D-191-01）。DB の列ではなく、一覧の絞り込みの値。
 */
enum ImageOrigin: string
{
    // BlogOS で作った・取り込んだ画像で、WordPress のメディアにまだ登録していないもの
    case Blogos = 'blogos';
    // BlogOS で作った・取り込んだ画像で、WordPress のメディアに登録したもの
    case Registered = 'registered';
    // WordPress のメディアにだけあるもの（BlogOS の画像とつながっていない。BlogOS を通さずに WordPress で入れた画像）
    case WordPress = 'wordpress';

    public function label(): string
    {
        return match ($this) {
            self::Blogos     => 'BlogOS（WordPress に未登録）',
            self::Registered => 'BlogOS（WordPress に登録済み）',
            self::WordPress  => 'WordPress にだけある',
        };
    }
}
