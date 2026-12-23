<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ThemeService;
use App\Support\MenuItems;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ヘッダーのメニューの種類のアイコン（partials/menu-icon。D-205-01）。
 */
class MenuIconTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_menu_group_has_an_icon_before_its_code_and_label(): void
    {
        app(ThemeService::class)->select('ironman', null);
        $this->actingAs(User::factory()->create());
        \App\Models\Blog::create(['home' => 'https://blog.example.test', 'display_name' => 'Example Blog', 'is_selected' => true]);

        $html = $this->get(route('home'))->assertOk()->getContent();
        $groups = MenuItems::groups(true);

        // 種類の数だけアイコンがあり、どれも形（path・circle・rect）を持つ
        preg_match_all('#<summary>\s*<svg class="site-menu-icon"[^>]*>(.*?)</svg>\s*<span class="site-menu-text">\s*<span class="site-menu-code">(\w+)</span>#s', $html, $matches, PREG_SET_ORDER);
        $this->assertSame(array_column($groups, 'code'), array_column($matches, 2));
        foreach ($matches as $match) {
            $this->assertMatchesRegularExpression('/<(path|circle|rect)\b/', $match[1], $match[2] . ' のアイコンに形がありません。');
        }
    }

    public function test_blank_theme_hides_the_icons(): void
    {
        $this->assertMatchesRegularExpression('/\.site-menu-code,\s*\.site-menu-icon\s*\{\s*display: none;/', file_get_contents(public_path('css/blogos.css')));
        $this->assertMatchesRegularExpression('/\.site-menu-icon\s*\{[^}]*display: block;/', file_get_contents(public_path('themes/ironman/css/components/menu.css')));
    }
}
