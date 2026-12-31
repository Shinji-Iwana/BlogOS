<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * 画面を移るときのロード中の表示（D-163-01。docs/BLOGOS_UI.md 1-1）：リンクを押す・フォームを送ると、画面全体を薄くし、青のロード中の動きを出す。
 * 動きそのもの（出す・出さない）は、ブラウザで確かめる（確認画面 r89・loading-preview）。ここでは、部品があることと、決まりの要の部分を確かめる
 */
class PageLoadingTest extends TestCase
{
    public function test_script_and_style(): void
    {
        $js = file_get_contents(public_path('js/blogos.js'));
        // リンク・フォームの送信・form.submit() で出し、戻ったとき（pageshow）に消す。ほかの処理が止めたものは出さない（window で受ける）
        $this->assertStringContainsString("window.addEventListener('click',", $js);
        $this->assertStringContainsString("window.addEventListener('submit',", $js);
        $this->assertStringContainsString('HTMLFormElement.prototype.submit = function', $js);
        $this->assertStringContainsString("window.addEventListener('pageshow', hidePageLoading);", $js);
        $this->assertStringContainsString('event.defaultPrevented', $js);
        $this->assertStringContainsString('[data-no-loading]', $js);
        $this->assertStringContainsString('const PAGE_LOADING_TIMEOUT = 120000;', $js);
        $this->assertStringContainsString("document.addEventListener('DOMContentLoaded', initPageLoading);", $js);

        // 画面のパネル（トップページのリンク・パンくずリスト・読み込み直す）も、パネルの中の画面の部分だけに出し、パネルの中の画面が開いたら・閉じたら消す（D-163-02・D-163-03）
        $this->assertMatchesRegularExpression("/BlogOS\.openScreen = function \(url\) \{.*?showDrawerLoading\(\);\s*frame\.src = url;/s", $js);
        $this->assertMatchesRegularExpression("/BlogOS\.closeScreen = function \(\) \{.*?hidePageLoading\(\);/s", $js);
        $this->assertMatchesRegularExpression("/showDrawerLoading\(\);\s*frame\.src = crumb\.url;/", $js);
        $this->assertMatchesRegularExpression("/showDrawerLoading\(\);\s*try \{\s*frame\.contentWindow\.location\.replace/", $js);
        $this->assertMatchesRegularExpression("/function showDrawerLoading\(\) \{.*?element\.style\.top = frame\.offsetTop \+ 'px';\s*showPageLoading\(drawer\);/s", $js);
        $this->assertMatchesRegularExpression("/frame\.addEventListener\('load', \(\) => \{\s*\/\/[^\n]*\n\s*hidePageLoading\(\);/", $js);

        $css = file_get_contents(public_path('css/blogos.css'));
        // 画面全体を黒で薄くし、ポップアップ（9999）・ツールチップ（10000）より上に出す。動きは青
        $this->assertMatchesRegularExpression('/\.page-loading \{[^}]*position: fixed;[^}]*inset: 0;[^}]*z-index: 10001;[^}]*background: rgba\(0, 0, 0, 0\.6\);/', $css);
        $this->assertStringContainsString('.page-loading.is-active {', $css);
        // 画面のパネルの中に出すものは、パネルの中で位置を決める（D-163-03）
        $this->assertMatchesRegularExpression('/\.page-loading-inner \{\s*position: absolute;/', $css);
        $this->assertStringContainsString('@keyframes page-loading-spin', $css);
        $this->assertStringContainsString('#4fd3ff', $js);
    }

    /**
     * 中身は、出すたびに入れる。テーマが BlogOS.loadingMarkup() を用意していれば、その中身（ironman は選んだ種類。D-201）
     */
    public function test_theme_can_give_the_loading_markup(): void
    {
        $js = file_get_contents(public_path('js/blogos.js'));
        $this->assertMatchesRegularExpression("/function showPageLoading\(container = document\.body\) \{.*?if \(!element\.classList\.contains\('is-active'\)\) \{\s*element\.innerHTML = typeof BlogOS\.loadingMarkup === 'function' \? BlogOS\.loadingMarkup\(\) : BlogOS\.loadingSpinner;/s", $js);
        $this->assertStringContainsString('BlogOS.showPageLoading = () => showPageLoading();', $js);
        $this->assertStringContainsString('BlogOS.hidePageLoading = hidePageLoading;', $js);

        $theme = file_get_contents(public_path('themes/ironman/js/script.js'));
        $this->assertStringContainsString('window.BlogOS.loadingMarkup = () => {', $theme);
        // 右パネルの中で画面を移るときの、待つ間の表示も同じ中身
        $this->assertStringContainsString('spinner.innerHTML = window.BlogOS.loadingMarkup();', $theme);
        foreach (['reactor', 'aim', 'radar', 'boot', 'eyes'] as $kind) {
            $this->assertMatchesRegularExpression("/\n        {$kind}: '/", $theme, $kind);
        }

        $style = file_get_contents(public_path('themes/ironman/css/style.css'));
        $this->assertStringContainsString('@import url("animation/loading.css");', $style);
        $this->assertStringContainsString('html[data-fx-loading="off"] .page-loading-spinner', file_get_contents(public_path('themes/ironman/css/accessibility.css')));
    }

    /**
     * ダウンロードのリンクは、画面を移らないため download を付ける（ロード中の表示を出さない）
     */
    public function test_download_link_has_download_attribute(): void
    {
        // バックアップの表の1行は、部品 server/partials/backup-row（D-177-01）
        $view = file_get_contents(resource_path('views/server/partials/backup-row.blade.php'));
        // ファイルは「アイコン＋短い名前・容量・状態」の3行の枠で、枠の全体がリンク（D-224-01）
        $this->assertStringContainsString("<a href=\"{{ route('server.backups.download', ['backup' => \$row->id, 'key' => \$file['key']]) }}\" download class=\"backup-file ", $view);
    }
}
