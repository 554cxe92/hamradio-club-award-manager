<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;

class LocaleController extends Controller
{
    private const SUPPORTED = ['en', 'de', 'fr', 'it'];

    public function switch(string $locale): RedirectResponse
    {
        if (in_array($locale, self::SUPPORTED)) {
            session(['locale' => $locale]);
        }

        return redirect()->back();
    }
}
