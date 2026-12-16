<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ButtonIcon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * ボタンの名前の左のアイコン（D-121-01。docs/BLOGOS_UI.md 4-4）：WordPress を変えるボタンは WordPress、BlogOS の中だけを変えるボタンはアークリアクター。
 */
class ButtonIconTest extends TestCase
{
    use RefreshDatabase;

    /**
     * WordPress を変える送るボタン（画面のファイル => 数）。確認画面「WordPress を変えるボタンの名前の一覧」の13個から、記事のゴミ箱へ移動を除いた11個（カテゴリなどの完全削除は、共通の削除のポップアップへ。D-128-04）
     * （記事のゴミ箱へ移動は、なくした。D-124-01。古い画像の移し替えの「確認済みの画像を WordPress に登録する」「承認して反映する」も、なくした。D-194-01）
     */
    private const WORDPRESS_BUTTONS = [
        'drafts/link-switch.blade.php'     => 1, // チェックした編集案を反映する
        'drafts/push.blade.php'            => 1, // WordPressへ反映する
        'images/show.blade.php'            => 1, // WordPress のメディアに登録する
        'partials/delete-modal.blade.php'  => 1, // 共通の削除のポップアップの「削除」（記事の完全削除。D-125-01）
        'categories/partials/create-modal.blade.php' => 1, // カテゴリのポップアップ（新規のモード）の「登録」（WordPress にカテゴリを作る。カテゴリ一覧・子カテゴリ案で共通の部品。D-141-02・D-152-01）
        'categories/show.blade.php'        => 1, // カテゴリの詳細の、編集のポップアップの「更新」（D-128-01。タグ・メディアの画面から切り分けた。D-143-01）
        'terms/edit.blade.php'             => 1, // 編集のポップアップの「更新」（メディア。完全に削除は、共通の削除のポップアップへ。D-128-01。タグは tags/show へ切り分けた。D-161-01）
        'tags/partials/create-modal.blade.php' => 1, // タグのポップアップ（新規のモード）の「登録」（WordPress にタグを作る。D-161-01）
        'tags/show.blade.php'              => 1, // タグの詳細の、編集のポップアップの「更新」（D-161-01）
    ];

    public function test_icon_kinds_and_tooltips(): void
    {
        $this->assertSame([ButtonIcon::WORDPRESS, ButtonIcon::BLOGOS], ButtonIcon::ALL);

        $wordpress = view('partials.button-icon', ['to' => ButtonIcon::WORDPRESS])->render();
        $this->assertStringContainsString('<span class="button-icon" data-button-icon="wordpress" title="' . ButtonIcon::LABELS[ButtonIcon::WORDPRESS] . '"><svg', $wordpress);
        // 1つのページに何度も出すため、切り抜き（mask）の id は1つずつ変える
        $again = view('partials.button-icon', ['to' => ButtonIcon::WORDPRESS])->render();
        preg_match('/<mask id="([^"]+)"/', $wordpress, $first);
        preg_match('/<mask id="([^"]+)"/', $again, $second);
        $this->assertNotSame($first[1], $second[1]);
        $this->assertStringContainsString('mask="url(#' . $second[1] . ')"', $again);

        $blogos = view('partials.button-icon', ['to' => ButtonIcon::BLOGOS])->render();
        $this->assertStringContainsString('<span class="button-icon" data-button-icon="blogos" title="' . ButtonIcon::LABELS[ButtonIcon::BLOGOS] . '"><svg', $blogos);
        // アークリアクター：内側の点線のリングと、逆三角（▽）
        $this->assertStringContainsString('stroke-dasharray', $blogos);
        $this->assertStringContainsString('<path d="M7.5 9.3h9L12 17.1z"', $blogos);
        // 色はボタンの文字の色
        $this->assertStringNotContainsString('#8fe9ff', $blogos);
        $this->assertStringContainsString('currentColor', $blogos);

        $css = file_get_contents(public_path('css/blogos.css'));
        $this->assertMatchesRegularExpression('/\.button-icon svg \{[^}]*width: 1\.2em;/', $css);

        $this->expectException(\InvalidArgumentException::class);
        ButtonIcon::label('google');
    }

    /**
     * 全ての画面の送るボタンに、どちらを変えるかのアイコンが付いている。付けないのは、GET のフォーム（絞り込み・取得）とログインだけ
     */
    public function test_every_submit_button_is_classified(): void
    {
        $wordpress = [];
        $missing = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            $source = $file->getContents();
            $offset = 0;
            while (($start = strpos($source, '<button', $offset)) !== false) {
                $end = $this->tagEnd($source, $start);
                $offset = $end + 1;
                $tag = substr($source, $start, $end - $start + 1);
                if (str_contains($tag, 'type="button"') || preg_match('/blog-switch-button|logout-button|voice-button/', $tag)) {
                    continue;
                }
                $after = substr($source, $end + 1, 80);
                if (preg_match("/^@include\('partials\.button-icon', \['to' => '(wordpress|blogos)'\]\)/", $after, $m)) {
                    if ($m[1] === 'wordpress') {
                        $wordpress[$relative] = ($wordpress[$relative] ?? 0) + 1;
                    }

                    continue;
                }
                // 付けない：GET のフォーム・ログイン・ポップアップの送るボタン（partials/modal-submit は自分で付ける）
                $before = substr($source, 0, $start);
                $form = strrpos($before, '<form');
                $closed = strrpos($before, '</form>');
                $method = 'GET';
                if ($form !== false && ($closed === false || $form > $closed)) {
                    preg_match('/method="(\w+)"/i', substr($source, $form, strpos($source, '>', $form) - $form), $mm);
                    $method = strtoupper($mm[1] ?? 'GET');
                }
                if ($method === 'GET' || $relative === 'auth/login-form.blade.php' || $relative === 'partials/modal-submit.blade.php') {
                    continue;
                }
                $missing[] = $relative . '：' . trim(strip_tags(substr($source, $end + 1, 60)));
            }
        }

        // ポップアップの送るボタン（partials/modal-submit）に WordPress のアイコンを渡しているもの
        foreach (File::allFiles(resource_path('views')) as $file) {
            $count = preg_match_all('/@include\(\'partials\.modal-submit\', \[[^\]]*\'submitIcon\' => (?:\'wordpress\'|\\\\App\\\\Support\\\\ButtonIcon::WORDPRESS)/', $file->getContents());
            if ($count > 0) {
                $relative = str_replace('\\', '/', $file->getRelativePathname());
                $wordpress[$relative] = ($wordpress[$relative] ?? 0) + $count;
            }
        }

        $this->assertSame([], $missing, 'アイコンのない送るボタン');
        ksort($wordpress);
        $expected = self::WORDPRESS_BUTTONS;
        ksort($expected);
        $this->assertSame($expected, $wordpress);
        // 11個のボタン（記事のゴミ箱へ移動は、なくした。D-124-01。記事とカテゴリ・タグ・メディアの完全削除は、共通の削除のポップアップへ。D-125-01・D-128-04）
        // カテゴリ一覧の新規のポップアップの「登録」を足して12個（D-141-02）。カテゴリの詳細をタグ・メディアの画面から切り分け、編集の「更新」が2つの画面に分かれて13個（D-143-01）
        // カテゴリの立ち上げの「新しい技術（親カテゴリ）を始める」の「WordPress に作る」をなくして12個（カテゴリ一覧の新規から作る。D-145-03）
        // カテゴリの立ち上げの画面（公開・親ロードマップの3つ）をなくして9個（D-157-02）
        // タグ一覧の新規のポップアップの「登録」と、タグの詳細の編集の「更新」（タグ・メディアの画面から切り分けた）を足して11個（D-161-01）
        // 投稿詳細の「確認済みの画像を WordPress に登録する」と、古い画像の置き換えの「承認して反映する」をなくして9個（D-194-01）
        $this->assertSame(9, array_sum($expected));
    }

    public function test_icons_are_rendered_in_pages(): void
    {
        $this->actingAs(User::factory()->create());
        $html = $this->get(route('scheduled-tasks.runs'))->assertOk()->getContent();

        // ポップアップの送るボタン（BlogOS）
        $this->assertStringContainsString('data-button-icon="blogos"', $html);
        // 絞り込み（GET）のボタン（条件パネルの「検索」）には付けない
        $this->assertStringContainsString('<div class="list-filter-actions"><button type="submit" class="btn-secondary">検索</button></div>', $html);
        // ページの中の WordPress のアイコンの切り抜きの id は、重ならない
        preg_match_all('/<mask id="([^"]+)"/', $html, $ids);
        $this->assertSame(count($ids[1]), count(array_unique($ids[1])));
    }

    /**
     * 開始タグの「>」の位置（属性の中の @disabled(…->…) や {{ … }} の「>」は飛ばす）
     */
    private function tagEnd(string $source, int $start): int
    {
        $depth = 0;
        $braces = 0;
        $length = strlen($source);
        for ($i = $start; $i < $length; $i++) {
            if (substr($source, $i, 2) === '{{') {
                $braces++;
                $i++;
            } elseif (substr($source, $i, 2) === '}}') {
                $braces--;
                $i++;
            } elseif ($source[$i] === '(') {
                $depth++;
            } elseif ($source[$i] === ')') {
                $depth--;
            } elseif ($source[$i] === '>' && $depth === 0 && $braces === 0) {
                return $i;
            }
        }

        return $length - 1;
    }
}
