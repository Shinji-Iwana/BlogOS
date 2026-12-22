<?php

namespace App\Support;

/**
 * ironman テーマのアニメーションの設定（D-73-02・D-198）。
 *
 * 画面「アニメーション」（一覧）と、動きを見比べる画面が使う、項目・種類・説明・負荷・初めの値。
 * 設定は DB ではなく、ブラウザごと（localStorage の blogos.animations）に保存する。負荷は機器・画面の大きさで変わり、機器ごとに選べるようにするため。
 * 読み書きは public/js/animations.js（一覧）と public/themes/ironman/js/script.js（反映）。項目・種類・初めの値は、script.js の ANIMATION_DEFAULTS・ANIMATION_VALUES と同じにする。
 */
class Animations
{
    /**
     * 使えるテーマ（ほかのテーマには、動かすものがない）
     */
    public const THEME = 'ironman';

    /**
     * 適用範囲（一覧は、この順にまとめて出す）：[名前, 説明]
     */
    public const SCOPES = [
        'common' => ['共通', '右パネルを開いているかどうかに関係なく動くもの'],
        'top'    => ['トップページ', 'トップページ（右パネルを開いていないとき）だけで動くもの'],
        'panel'  => ['パネル展開', '右パネルの展開に伴って動くもの'],
    ];

    /**
     * 負荷の段（軽い順。並べ替えに使う）。動いている間に使う CPU と、動いている時間（常に／マウスを乗せている間・開く間だけ）で決めた目安（測った値は D-73・D-198）
     */
    public const LOADS = ['ごく小', '小', '中', '大'];

    /**
     * 項目（一覧に出す順）。
     * init は初めの値 [有効か, 種類]。types は種類 [値 => [名前, 説明]]。compare は、動きを見比べる画面（SCREENS のキー。reactor は画面「アークリアクターの動き」）
     */
    public const ITEMS = [
        'reactor' => [
            'scope' => 'common', 'label' => 'アークリアクター', 'load' => '大',
            'tip' => '光の脈打ち・コイルの電気・周りの円の回転です。トップページでも、右パネルを開いている間も、同じ設定で動きます。止めている間は、光の脈打ちの一番暗いところで止めます（AI の実行中は、光ったまま止めます）。',
            'init' => [true, 'always'],
            'type_label' => '動かすとき',
            'types' => ['always' => ['常に動かす', ''], 'when' => ['次のときだけ動かす', '']],
            // 「次のときだけ動かす」の条件 [値 => [名前, 一覧に出す短い名前, 説明]]
            'when' => [
                'panel' => ['トップページのパネルにマウスを乗せている（指で触って選んだ）間', 'パネル', ''],
                'voice' => ['音声の操作中', '音声', ''],
                'sync'  => ['AIの実行中', 'AIの実行中', '同期・定期実行・AI の実行（編集案・新規記事・品質診断など）・画像の作成・Google の取得の間です（音声の操作は含みません）。'],
            ],
            'compare' => 'reactor',
        ],
        'modal' => [
            'scope' => 'common', 'label' => 'ポップアップの開き方', 'load' => '小',
            'tip' => 'ポップアップが開く・閉じるときの動きです。止めると、すぐに出て、すぐに消えます。',
            'init' => [false, 'hud'],
            'types' => [
                'hud'  => ['HUD展開', '右の端に光の線が立ち、左へ広がって開く。'],
                'holo' => ['ホログラム投影', '奥から起き上がって映り、ちらついて落ち着く。'],
                'scan' => ['スキャン', '真ん中から横の線が伸び、上から下へなぞって映す。'],
                'boot' => ['起動シーケンス', '四隅の枠 → 点灯 → 中身の順に出る。'],
            ],
            'compare' => 'modal',
        ],
        'grid' => ['scope' => 'common', 'label' => '背景の格子を流れる光', 'load' => '中', 'tip' => '画面いっぱいの光を、1秒に約60回描き直します（全画面・右パネルの中）。', 'init' => [true]],
        'button-flow' => ['scope' => 'common', 'label' => 'ボタン・メニューの枠を流れる電気', 'load' => '小', 'tip' => 'ヘッダーのボタンにマウスを乗せている間と、メニューを開いている間だけ動きます。', 'init' => [true]],
        'modal-flow' => ['scope' => 'common', 'label' => 'ポップアップの枠を流れる電気', 'load' => '小', 'tip' => 'ポップアップを開いている間だけ動きます。', 'init' => [true]],
        'blink' => ['scope' => 'common', 'label' => '点滅（要対応の状態の点・音声の操作中のマイク）', 'load' => 'ごく小', 'tip' => '', 'init' => [true]],
        'clock' => ['scope' => 'common', 'label' => 'ヘッダーの時計の秒', 'load' => 'ごく小', 'tip' => '止めると、時刻を分まで出し、1分ごとに進めます。', 'init' => [true]],
        'page' => ['scope' => 'common', 'label' => '画面を開いたときの動き', 'load' => 'ごく小', 'tip' => '画面がふわっと出る動きです（1回だけ）。', 'init' => [true]],
        'loading' => [
            'scope' => 'common', 'label' => 'ロード中の表示', 'load' => 'ごく小',
            'tip' => '画面を移るとき・右パネルの中の画面を開くときに、画面を暗くして真ん中に出す動きです（読み込んでいる間だけ）。止めると、二重の輪を止めたまま出します。',
            'init' => [true, 'ring'],
            'types' => [
                'ring'    => ['二重の輪', '逆向きに回る2つの輪と、脈打つ中心の点。'],
                'reactor' => ['アークリアクター', '逆三角の芯が光り、周りの10個の区切りが順に点って回る。'],
                'aim'     => ['照準', '四隅のかぎが寄って離れ、目盛りの輪が回る。'],
                'radar'   => ['レーダー', '扇形の光が回り、通ったところに点が浮かぶ。'],
                'boot'    => ['起動の文字', '帯が横に流れ、点検の文字が1行ずつ出る。'],
                'eyes'    => ['ヘルメットの目', 'マスクの両目が点り、光が横に走る。'],
            ],
            'compare' => 'loading',
        ],
        'crew' => [
            'scope' => 'top', 'label' => 'AI稼働状況の画像', 'load' => '中',
            'tip' => 'トップページの AI稼働状況の、動いている役の画像の動きです（休憩中・順番待ちの役は動きません）。',
            'init' => [true, 'bob'],
            'types' => [
                'bob'    => ['上下', '少しだけ上下する。'],
                'float'  => ['浮遊', 'ゆらゆら漂う。高く浮くと、足元の光が強まる。'],
                'pulse'  => ['鼓動', 'アークリアクターの鼓動のように、2回ずつ光って少しふくらむ。'],
                'holo'   => ['ホログラム', '走査線が流れ、ときどき映像がちらつく。'],
                'scan'   => ['スキャン', '光の線が、上から下へ繰り返しなぞる。'],
                'work'   => ['作業中', '小刻みに体を揺らし、ときどき首をかしげる。'],
                'glitch' => ['グリッチ', 'ふだんは静かで、ときどき映像が乱れる。'],
            ],
            'compare' => 'crew',
        ],
        'connectors' => ['scope' => 'top', 'label' => 'アークリアクターからの線を流れる電気', 'load' => '小', 'tip' => 'トップページで、パネルにマウスを乗せている間だけ、線を出して電気を流します。止めると、線は出ますが流れません。', 'init' => [true]],
        'panel-flow' => ['scope' => 'top', 'label' => 'トップページのパネルの枠を流れる電気', 'load' => '小', 'tip' => 'トップページのパネルにマウスを乗せている間だけ動きます（ほかの画面のパネルには流しません）。', 'init' => [true]],
        'drawer' => [
            'scope' => 'panel', 'label' => '右パネルの開き方', 'load' => '小',
            'tip' => 'トップページから、右パネルが開く・閉じるときの動きです。止めると、すぐに開いて、すぐに閉じます。',
            'init' => [true, 'slide'],
            'types' => [
                'slide' => ['スライド', '右からすべり込む。'],
                'hud'   => ['HUD展開', '右の端に光の線が立ち、左へ広がって開く。'],
                'holo'  => ['ホログラム投影', '奥から回り込んで映り、ちらついて落ち着く。'],
                'scan'  => ['スキャン', '細い線が出て、上から下へ光の線でなぞって映す。'],
                'boot'  => ['起動シーケンス', '四隅の枠 → 点灯 → 上の帯 → 中身の順に出る。'],
            ],
            'compare' => 'drawer',
        ],
        'drawer-reactor' => [
            'scope' => 'panel', 'label' => '右パネルを開いたときのアークリアクター', 'load' => 'ごく小',
            'tip' => '右パネルを開いたとき左にアークリアクターが出て、閉じたとき真ん中に戻る動きです。止めると、すぐに出て、すぐに戻ります。',
            'init' => [true, 'fade'],
            'types' => [
                'fade'   => ['フェード', 'ふわっと出る。'],
                'spin'   => ['回転しながら', '小さく回りながら、明るく立ち上がる。'],
                'move'   => ['移動', 'トップページの真ん中から、左の空いた所へ動く。'],
                'ignite' => ['点火', '暗いところから2回ちらついて、明るく灯る。'],
                'shock'  => ['衝撃波', '光って出た瞬間に、赤と金の輪が外へ広がる。'],
                'iris'   => ['中心から展開', '真ん中から円が広がって映る。'],
            ],
            'compare' => 'drawer-reactor',
        ],
        'drawer-nav' => [
            'scope' => 'panel', 'label' => '右パネルの中で画面を移るときの動き', 'load' => '小',
            'tip' => '右パネルの中で、リンク・パンくずリスト・再読み込みで画面を移るときの動きです。止めると、読み込めたらすぐに出ます（読み込み中の輪は出ます）。',
            'init' => [true, 'fade'],
            'types' => [
                'fade' => ['フェード', '暗い膜と回る輪のあと、次の画面の本文がふわっと出る。'],
                'sync' => ['右パネルに合わせる', '「右パネルの開き方」で選んだ種類と同じ系統の動きにします（スライドのときはフェード）。'],
                'hud'  => ['ワイプ', '光の線が横切って今の画面を消し、次の画面を映す。'],
                'holo' => ['ホログラム', '今の画面がちらついて消え、次の画面が走査線と一緒に映る。'],
                'scan' => ['スキャン', '光の線が走って消し、またなぞって映す。'],
                'boot' => ['起動', '今の画面が消え、四隅の枠が出て待ち、次の画面が点灯する。'],
            ],
            'compare' => 'drawer-nav',
        ],
    ];

    /**
     * 動きを見比べる画面（/animations/{キー}）。
     * labels・kinds：種類 [値 => 表の値（labels の順。null なら行を出さない）]。種類の名前と説明は ITEMS のもの（crew の off は、この画面だけ）。
     * view：カードに映す範囲 [左, 上, 幅, 高さ]（中の画面は 1440×900）。cycle：繰り返す動き（open：開く・閉じる／nav：進む・戻る／modal：ポップアップを開く・閉じる）
     */
    public const SCREENS = [
        'crew' => [
            'title'  => 'AI稼働状況の画像の動き',
            'link'   => 'AI稼働状況の画像の動きを見る',
            'about'  => "ironman のテーマのトップページの、AI稼働状況の画像の動きを、種類ごとに並べます（実際の画面と同じ動きです）。\n動くのは、動いている役の画像だけです（休憩中・順番待ちの役は動きません）。",
            'labels' => ['1回の長さ', '役ごとのずれ'],
            'kinds'  => [
                'bob'    => ['2.4秒', 'なし（そろって動く）'],
                'float'  => ['5秒', 'あり'],
                'pulse'  => ['2秒', 'あり'],
                'holo'   => ['4.5秒（ちらつきの間隔）', 'あり'],
                'scan'   => ['2.8秒', 'あり'],
                'work'   => ['2.4秒', 'あり'],
                'glitch' => ['3.6秒（乱れの間隔）', 'あり'],
                'off'    => ['なし', null],
            ],
        ],
        'drawer' => [
            'title'  => '右パネルの開き方',
            'link'   => '右パネルの開き方を見る',
            'about'  => 'ironman のテーマのトップページで、右パネルが開いて閉じるまでの動きを、種類ごとに並べます。',
            'view'   => [0, 0, 1440, 900],
            'cycle'  => 'open',
            'labels' => ['開く', '閉じる'],
            'kinds'  => [
                'slide' => ['0.25秒', '0.25秒（右へすべって戻る）'],
                'hud'   => ['0.6秒', '0.45秒（右の端の光の線に縮み、線が消える）'],
                'holo'  => ['0.75秒（走査線は0.9秒）', '0.5秒（ちらついて、右奥へ回り込んで消える）'],
                'scan'  => ['0.75秒', '0.5秒（光の線が下から上へなぞって消し、右へ抜ける）'],
                'boot'  => ['0.85秒（枠が消えるまで0.95秒）', '0.6秒（上の帯 → 中身の順に消灯し、枠が縮む）'],
            ],
        ],
        'drawer-reactor' => [
            'title'  => '右パネルを開いたときのアークリアクター',
            'link'   => '右パネルを開いたときのアークリアクターの動きを見る',
            'about'  => "ironman のテーマのトップページで、右パネルを開いたときに左へ出て、閉じたときに真ん中へ戻るアークリアクターの動きを、種類ごとに並べます。\n右パネルは、どれも「スライド」で開きます。",
            'view'   => [0, 92, 1010, 808],
            'cycle'  => 'open',
            'labels' => ['開く', '閉じる'],
            'kinds'  => [
                'fade'   => ['0.4秒', 'なし（すぐに真ん中へ戻る）'],
                'spin'   => ['0.7秒', '0.7秒（逆に回って小さく消え、真ん中に戻る）'],
                'move'   => ['0.75秒', '0.6秒（真ん中へ動いて戻る）'],
                'ignite' => ['1.1秒', '0.85秒（ちらついて消灯し、真ん中に戻る）'],
                'shock'  => ['0.8秒（輪は1.05秒）', '0.75秒（輪が内へ縮み、光って消え、真ん中に戻る）'],
                'iris'   => ['0.7秒', '0.7秒（円が真ん中へ縮んで消え、真ん中に戻る）'],
            ],
        ],
        'drawer-nav' => [
            'title'  => '右パネルの中で画面を移るときの動き',
            'link'   => '右パネルの中で画面を移るときの動きを見る',
            'about'  => "ironman のテーマの右パネルの中で、一覧から詳細へ進み、パンくずリストで戻るときの動きを、種類ごとに並べます。\n中の画面は、すぐに読み込める見本です。実際の画面で読み込みに時間がかかると、その間は回る輪が出ます。",
            'view'   => [540, 92, 900, 808],
            'cycle'  => 'nav',
            'labels' => ['消える', '映る', '戻るとき'],
            'kinds'  => [
                'fade' => ['なし（暗い膜がかかる）', '0.35秒', '同じ動き'],
                'hud'  => ['0.28秒', '0.45秒', '逆向き（左から右）'],
                'holo' => ['0.28秒', '0.5秒（走査線は0.6秒）', '逆向き（ずれる向き）'],
                'scan' => ['0.28秒', '0.45秒', '逆向き（下から上）'],
                'boot' => ['0.28秒', '0.45秒', '消えるときのずれる向きだけ逆'],
            ],
        ],
        'loading' => [
            'title'  => 'ロード中の表示',
            'link'   => 'ロード中の表示を見る',
            'about'  => "ironman のテーマで、画面を移るときに出す、ロード中の表示を、種類ごとに並べます（画面の真ん中のあたりを映します）。\n右パネルの中の画面を読み込む間も、同じ表示を出します。",
            'view'   => [420, 262, 600, 376],
            'cycle'  => 'loading',
            'labels' => ['1回の長さ', '文字'],
            'kinds'  => [
                'ring'    => ['1.1秒（内側の輪は2.2秒）', 'なし'],
                'reactor' => ['1.2秒（外の点の輪は6秒）', 'LOADING／読み込み中'],
                'aim'     => ['1.4秒（目盛りの輪は3秒）', 'LOADING／読み込み中'],
                'radar'   => ['1.6秒', 'SCANNING／読み込み中'],
                'boot'    => ['1.1秒（点検の文字は2.4秒）', 'LOADING／読み込み中'],
                'eyes'    => ['1.4秒', 'LOADING／読み込み中'],
            ],
        ],
        'modal' => [
            'title'  => 'ポップアップの開き方',
            'link'   => 'ポップアップの開き方を見る',
            'about'  => 'ironman のテーマで、ポップアップ（例：テーマ切替）が開いて閉じるまでの動きを、種類ごとに並べます。',
            'view'   => [320, 240, 800, 420],
            'cycle'  => 'modal',
            'labels' => ['開く', '閉じる'],
            'kinds'  => [
                'hud'  => ['0.6秒', '0.45秒（右の端の光の線に縮み、線が消える）'],
                'holo' => ['0.75秒（走査線は0.9秒）', '0.5秒（ちらついて、奥へ倒れて消える）'],
                'scan' => ['0.75秒', '0.5秒（光の線が下から上へなぞって消し、真ん中へ縮む）'],
                'boot' => ['0.7秒（枠が消えるまで0.85秒）', '0.55秒（中身 → 面の順に消灯し、枠が縮む）'],
            ],
        ],
    ];

    /**
     * 見比べる画面の、種類の名前と説明
     *
     * @return array{0: string, 1: string}
     */
    public static function kind(string $screen, string $kind): array
    {
        [$label, $description] = self::ITEMS[$screen]['types'][$kind] ?? ['動かさない', '画像は止めたまま。'];

        return [$label, preg_replace('/。$/u', '', $description)];
    }

    /**
     * 「動きを見る」のリンク（見比べる画面のない項目は null）
     *
     * @return array{url: string, label: string}|null
     */
    public static function compareLink(string $key): ?array
    {
        $screen = self::ITEMS[$key]['compare'] ?? null;

        return match ($screen) {
            null      => null,
            'reactor' => ['url' => route('reactor.compare'), 'label' => 'アークリアクターの動きを見る'],
            default   => ['url' => route('animations.show', $screen), 'label' => self::SCREENS[$screen]['link']],
        };
    }

    /**
     * 初めの値（保存する形。script.js の ANIMATION_DEFAULTS と同じ）
     *
     * @return array<string, string>
     */
    public static function defaults(): array
    {
        $defaults = [];
        foreach (self::ITEMS as $key => $item) {
            if ($key === 'reactor') {
                $defaults[$key] = $item['init'][1];
                foreach (array_keys($item['when']) as $condition) {
                    $defaults["reactor-{$condition}"] = 'on';
                }

                continue;
            }
            $defaults[$key] = $item['init'][0] ? 'on' : 'off';
            if (isset($item['types'])) {
                $defaults["{$key}-type"] = $item['init'][1];
            }
        }

        return $defaults;
    }

    /**
     * 見比べる画面で使う、決まった設定（html の data-anim-fixed）。全て止めて、見比べる動きだけを動かす。
     *
     * @param  array<string, string>  $on  動かすもの（例：['drawer' => 'on', 'drawer-type' => 'hud']）
     * @return array<string, string>
     */
    public static function still(array $on = []): array
    {
        $off = array_map(fn () => 'off', array_filter(self::defaults(), fn (string $key) => ! str_ends_with($key, '-type'), ARRAY_FILTER_USE_KEY));

        return array_merge($off, $on);
    }

    /**
     * カードの中の縮めたトップページの設定（見比べる動きと、その前後に要る動きだけ）
     *
     * @return array<string, string>
     */
    public static function stage(string $screen, string $kind): array
    {
        $panel = ['page' => 'on', 'drawer' => 'on', 'drawer-type' => 'slide', 'drawer-reactor' => 'on', 'drawer-reactor-type' => 'fade'];

        $around = match ($screen) {
            'modal'   => ['modal-flow' => 'on'],
            'loading' => [],
            default   => $panel,
        };

        return self::still(array_merge($around, [$screen => 'on', "{$screen}-type" => $kind]));
    }
}
