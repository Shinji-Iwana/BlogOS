<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ModalMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ポップアップのモード（D-100）：題名の左のアイコンと、送るボタンの名前。
 */
class ModalModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    /**
     * ポップアップ（id）の、開始タグから閉じるまでの HTML の一部（次のポップアップの手前まで）
     */
    private function modalHtml(string $html, string $id): string
    {
        $start = strpos($html, 'id="' . $id . '"');
        $this->assertNotFalse($start, "ポップアップ {$id} がない");
        // 自分の class（id の直後）を飛ばして、次のポップアップの手前まで
        $own = strpos($html, 'class="blog-switch-modal', $start);
        $next = strpos($html, 'class="blog-switch-modal', $own + 1);

        return substr($html, $start, $next === false ? null : $next - $start);
    }

    public function test_each_popup_has_its_mode_icon_and_submit_label(): void
    {
        $html = $this->get(route('scheduled-tasks.runs'))->assertOk()->getContent();

        $expected = [
            // 残高は「残高の見込み」パネルの編集のアイコンで開くため、編集のモード（D-181-02）
            'credit-balance-modal'      => 'edit',
            'credit-purchase-modal'     => 'create',
            'blog-register-modal'       => 'create',
            'voice-settings-modal'      => 'edit',
            'scheduled-blogs-sync-modal' => 'edit',
            'theme-switch-modal'        => 'switch',
        ];
        foreach ($expected as $id => $mode) {
            $modal = $this->modalHtml($html, $id);
            $this->assertStringContainsString('data-modal-mode="' . $mode . '"', $modal, $id);
            // 題名は共通の部品（4つのアイコンを置き、CSS でモードに合うものだけを見せる）
            $this->assertStringContainsString('<h2 class="modal-title">', $modal, $id);
            $this->assertStringContainsString('data-modal-icon="' . $mode . '"', $modal, $id);
            // アイコンには、マウスを乗せるとツールチップで名前を出す（D-108-01）
            foreach (ModalMode::ICON_LABELS as $iconMode => $label) {
                $this->assertStringContainsString('<span data-modal-icon="' . $iconMode . '" title="' . $label . '"><svg', $modal, $id);
            }
            // 送るボタンの名前は、モードで決める
            // 名前の左に、BlogOS のアイコン（今のポップアップは、どれも BlogOS の中だけを変える。D-121-01）
            $this->assertMatchesRegularExpression('/<button type="submit" data-modal-submit\s*>\s*<span class="button-icon" data-button-icon="blogos"[^>]*>.*?<\/span>\s*<span data-modal-submit-label>' . ModalMode::SUBMIT_LABELS[$mode] . '<\/span><\/button>/us', $modal, $id);
        }

        // 題名（D-100-04）：新規のポップアップの題名から「～を登録」を外し、テーマは「テーマ切替」（ブログ切替とそろえる）
        foreach (['credit-balance-modal' => 'OpenAIの画面で見た残高', 'credit-purchase-modal' => '課金額', 'blog-register-modal' => 'ブログ', 'theme-switch-modal' => 'テーマ切替'] as $id => $title) {
            $this->assertStringContainsString('<span class="modal-title-text">' . $title . '</span>', $this->modalHtml($html, $id), $id);
        }

        // これまでのボタンの名前は、もう出さない
        foreach (['残高を登録する', '課金を登録する', '確認して登録する', '接続を確認して保存する'] as $old) {
            $this->assertStringNotContainsString('>' . $old . '<', $html, $old);
        }

        // 入力欄のラベルは青、値は白（ironman。スマホの表のカードの列の見出しと同じ形。D-109-01）
        $css = file_get_contents(public_path('themes/ironman/css/components/header.css'));
        $this->assertMatchesRegularExpression('/\.site-modal \.modal-label \{[^}]*color: var\(--im-cyan\);/', $css);

        // 開く要素の data-modal-mode で、モードを変えて開ける（ボタンの名前は ModalMode の1か所から）
        $this->assertStringContainsString('opener.dataset.modalMode', $html);
        $this->assertStringContainsString('const submitLabels = ' . json_encode(ModalMode::SUBMIT_LABELS), $html);
        // モードを変えても、名前だけを書き換え、左のアイコンは残す（D-121-01）
        $this->assertStringContainsString("button.querySelector('[data-modal-submit-label]')", $html);
    }

    public function test_info_mode_has_no_submit_label_and_unknown_mode_is_rejected(): void
    {
        $this->assertNull(ModalMode::submitLabel(ModalMode::INFO));
        $this->assertSame('登録', ModalMode::submitLabel(ModalMode::CREATE));

        $this->expectException(\InvalidArgumentException::class);
        ModalMode::submitLabel('remove');
    }

    /**
     * 削除のモード（D-120-01）：ごみ箱のアイコン、送るボタンは「削除」。見た目は、ほかのモードの送るボタンと同じ（赤枠にしない）
     */
    public function test_delete_mode_has_trash_icon_and_delete_button(): void
    {
        $this->assertSame('削除', ModalMode::submitLabel(ModalMode::DELETE));
        $this->assertSame('削除', ModalMode::ICON_LABELS[ModalMode::DELETE]);

        $title = view('partials.modal-title', ['title' => 'カテゴリ'])->render();
        $this->assertStringContainsString('<span data-modal-icon="delete" title="削除"><svg', $title);

        // 送るボタンは、ほかのモード（更新など）と同じ形（class なし。アイコンも同じ）で、名前だけが「削除」
        $submit = view('partials.modal-submit', ['mode' => ModalMode::DELETE])->render();
        $this->assertMatchesRegularExpression('/<button type="submit" data-modal-submit\s*>\s*<span class="button-icon" data-button-icon="blogos"[^>]*>.*?<\/span>\s*<span data-modal-submit-label>削除<\/span><\/button>/us', $submit);
        $this->assertStringNotContainsString('btn-danger', $submit);

        // アイコンの出し分けの CSS
        $css = file_get_contents(public_path('css/blogos.css'));
        $this->assertStringContainsString('[data-modal-mode="delete"] .modal-mode-icon > [data-modal-icon="delete"]', $css);
        // 削除のモードのアイコンは、赤い線と赤いアイコン（ironman。パネルの右端の削除のアイコンと同じ赤。D-127-01）
        $ironman = file_get_contents(public_path('themes/ironman/css/components/header.css'));
        $this->assertMatchesRegularExpression('/\[data-modal-mode="delete"\] \.modal-mode-icon \{[^}]*color: var\(--im-red\);/', $ironman);
        $this->assertMatchesRegularExpression('/\[data-modal-mode="delete"\] \.modal-mode-icon::after \{[^}]*background: rgba\(255, 90, 82, 0\.6\);/', $ironman);
        $form = file_get_contents(public_path('themes/ironman/css/components/form.css'));
        $this->assertStringContainsString('--btn-line: rgba(255, 90, 82, 0.6);', $form);

        // 開く要素の data-modal-mode="delete" で切り替える JavaScript（モードの一覧は ModalMode から。ボタンの見た目は変えない）
        $html = $this->get(route('scheduled-tasks.runs'))->assertOk()->getContent();
        $this->assertStringContainsString('const modalModes = ' . json_encode(ModalMode::ALL), $html);
        $this->assertStringNotContainsString('dangerModes', $html);
    }

    /**
     * AI のモード（D-150-01）：OpenAI のアイコン（BlogOS の中の SVG）、送るボタンは「実行」（アークリアクターのアイコン）と「キャンセル」。
     * 共通の AI のポップアップ（partials/ai-modal）は「実行方式」の枠に、手動実行・API実行、モデルと推論の深さ（左右に半分ずつ）、その下に Web検索を使う
     */
    public function test_ai_mode_has_openai_icon_and_run_button(): void
    {
        $this->assertSame('実行', ModalMode::submitLabel(ModalMode::AI));
        $this->assertSame('AI', ModalMode::ICON_LABELS[ModalMode::AI]);

        $title = view('partials.modal-title', ['title' => '子カテゴリの企画'])->render();
        $this->assertMatchesRegularExpression('#<span data-modal-icon="ai" title="AI"><svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M22\.2819 9\.8211#', $title);
        $css = file_get_contents(public_path('css/blogos.css'));
        $this->assertStringContainsString('[data-modal-mode="ai"] .modal-mode-icon > [data-modal-icon="ai"]', $css);

        // API実行を選べる状態（モデル・推論の深さ・Web検索の欄を出す）
        config(['services.openai.key' => 'sk-test']);
        \App\Models\Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);
        $html = $this->get(route('categories.suggestions.index'))->assertOk()->getContent();
        $modal = $this->modalHtml($html, 'category-planning-modal');
        $this->assertStringContainsString('data-modal-mode="ai"', $modal);
        $this->assertStringContainsString('<span class="modal-title-text">子カテゴリの企画</span>', $modal);
        $this->assertMatchesRegularExpression('/<button type="submit" data-modal-submit\s*>\s*<span class="button-icon" data-button-icon="blogos"[^>]*>.*?<\/span>\s*<span data-modal-submit-label>実行<\/span><\/button>\s*<button type="button" class="btn-secondary" data-modal-close>キャンセル<\/button>/us', $modal);
        $this->assertMatchesRegularExpression('#<fieldset class="ai-modal-method">\s*<legend>実行方式</legend>.*?name="execution_method" value="manual".*?name="execution_method" value="api".*?<div class="modal-field-row">.*?name="model".*?name="reasoning_effort".*?</div>\s*<p class="ai-modal-web-search">.*?name="web_search" value="1".*?</p>\s*<p class="text-muted ai-modal-note">Web検索ありの API 実行で、1回あたり約 <span class="num-unit">\$</span>0\.05 です。</p>\s*</fieldset>#us', $modal);
        // 消した文言
        $this->assertStringNotContainsString('記事の案は出しません', $modal);
        $this->assertStringNotContainsString('に届きます', $modal);
    }

    /**
     * ゴミ箱へ移動のモードは、なくした（D-124-01。D-123-01 で足したもの）。削除のアイコンも、×のない元の形に戻した
     */
    public function test_trash_mode_is_removed_and_delete_icon_is_plain(): void
    {
        // 選択のモードは、一覧の条件パネルの選択のポップアップのために足した（D-153-07）
        $this->assertSame([ModalMode::CREATE, ModalMode::EDIT, ModalMode::SWITCH, ModalMode::INFO, ModalMode::DELETE, ModalMode::AI, ModalMode::SELECT], ModalMode::ALL);
        $this->assertNotContains('ゴミ箱へ移動', ModalMode::SUBMIT_LABELS);

        $title = view('partials.modal-title', ['title' => 'カテゴリ'])->render();
        $this->assertStringNotContainsString('data-modal-icon="trash"', $title);
        // 削除のアイコンは、ごみ箱だけ（×を重ねない）
        $this->assertStringContainsString('<span data-modal-icon="delete" title="削除"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg></span>', $title);

        foreach ([public_path('css/blogos.css'), public_path('themes/ironman/css/components/header.css')] as $path) {
            $css = file_get_contents($path);
            $this->assertStringNotContainsString('data-modal-mode="trash"', $css, $path);
            $this->assertStringNotContainsString('modal-icon-cross', $css, $path);
        }
    }
}
