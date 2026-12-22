<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;

/** Language and theme preferences (non-sensitive). Form data is preserved client-side on switch. */
class PreferenceController extends Controller
{
    public function locale(Request $request, string $locale)
    {
        abort_unless(in_array($locale, SetLocale::SUPPORTED, true), 404);
        $request->session()->put('locale', $locale);
        $request->user()?->forceFill(['locale' => $locale])->save();

        return back()->withCookie(cookie()->forever('ff_locale', $locale, null, null, null, true, 'lax'));
    }

    public function theme(Request $request, string $theme)
    {
        abort_unless(in_array($theme, ['light', 'dark', 'system'], true), 404);
        $request->user()?->forceFill(['theme' => $theme])->save();

        return back()->withCookie(cookie()->forever('ff_theme', $theme, null, null, null, false, 'lax'));
    }
}
