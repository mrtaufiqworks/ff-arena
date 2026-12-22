<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    private function flatten(array $a, string $p = ''): array
    {
        $o = [];
        foreach ($a as $k => $v) {
            is_array($v) && ! array_is_list($v) ? $o += $this->flatten($v, "$p$k.") : $o["$p$k"] = true;
        }

        return $o;
    }

    #[Test] public function t066_t067_english_and_malay_have_identical_keys(): void
    {
        foreach (glob(lang_path('en/*.php')) as $file) {
            $name = basename($file);
            $en = $this->flatten(require $file);
            $ms = $this->flatten(require lang_path('ms/'.$name));
            $this->assertSame([], array_keys(array_diff_key($en, $ms)), "ms/{$name} missing keys");
            $this->assertSame([], array_keys(array_diff_key($ms, $en)), "ms/{$name} extra keys");
        }
    }

    #[Test] public function pages_render_in_both_languages(): void
    {
        $this->get('/')->assertOk()->assertSee('Registration fee');
        $this->withCookie('ff_locale', 'ms')->get('/')->assertOk();
        $this->post(route('locale.set', 'ms'));
        $this->get('/')->assertSee('Yuran pendaftaran');
        $this->get(route('login'))->assertSee('Log masuk');
    }

    #[Test] public function t068_t069_theme_preference_is_applied(): void
    {
        $this->post(route('theme.set', 'dark'))->assertCookie('ff_theme', 'dark', false);
        $this->withUnencryptedCookie('ff_theme', 'dark')->get('/')->assertSee('data-theme="dark"', false);
        $this->withUnencryptedCookie('ff_theme', 'light')->get('/')->assertSee('data-theme="light"', false);
        $this->withUnencryptedCookie('ff_theme', 'evil"><script>')->get('/')->assertSee('data-theme="system"', false);
    }
}
