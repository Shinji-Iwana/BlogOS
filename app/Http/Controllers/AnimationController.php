<?php

namespace App\Http\Controllers;

use App\Services\ThemeService;
use App\Support\Animations;
use Illuminate\Http\Response;

/**
 * ironman テーマのアニメーションの設定（D-198）。メニューの「設定 → アニメーション」。
 *
 * 設定はブラウザに保存するため、ここでは画面を出すだけ（保存・並べ替えは public/js/animations.js）。
 */
class AnimationController extends Controller
{
    public function __construct(protected ThemeService $theme)
    {
    }

    /**
     * 一覧。ほかのテーマのときは、使えないことだけを出す（メニューにも出さない）
     */
    public function index()
    {
        return view('animations.index', ['available' => $this->available()]);
    }

    /**
     * 動きを種類ごとに並べて見比べる画面
     */
    public function show(string $screen)
    {
        if (! $this->available()) {
            return redirect()->route('animations.index');
        }
        $definition = Animations::SCREENS[$screen] ?? abort(404);

        return view($screen === 'crew' ? 'animations.crew' : 'animations.compare', ['key' => $screen, 'screen' => $definition]);
    }

    /**
     * 見比べる画面のカードの中：縮めたトップページ（見本。DB のデータは使わない）。
     * $page（list・detail）があれば、その右パネルの中に開く画面。スコアの円グラフは、円グラフの見本だけ（D-202）
     */
    public function stage(string $screen, string $kind, ?string $page = null): Response
    {
        abort_unless($this->available() && isset(Animations::SCREENS[$screen]['view'], Animations::SCREENS[$screen]['kinds'][$kind]), 404);

        abort_if($screen === 'score' && $page !== null, 404);

        $view = match (true) {
            $screen === 'score' => 'animations.stage-score',
            $page === null      => 'animations.stage',
            default             => 'animations.stage-page',
        };
        $response = response()->view($view, [
            'fixed'  => Animations::stage($screen, $kind),
            'screen' => $screen,
            'kind'   => $kind,
            'page'   => $page,
        ]);

        // 右パネルの中の画面は、見比べている間に何度も開くため、ブラウザに覚えさせる（サーバーに何度も取りに行かない・どのカードも同じ速さで映る）
        return $page === null ? $response : $response->header('Cache-Control', 'private, max-age=3600');
    }

    protected function available(): bool
    {
        return $this->theme->current() === Animations::THEME;
    }
}
