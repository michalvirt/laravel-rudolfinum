<?php

namespace App\Http\Controllers;

use App\Enums\ColorScheme;
use App\Http\Requests\UpdateColorSchemeRequest;
use Illuminate\Http\RedirectResponse;

class ColorSchemeController extends Controller
{
    /**
     * Switch the theme for the current session only.
     *
     * The choice is not stored in the database, so the saved color scheme of the user applies again after a login.
     */
    public function __invoke(UpdateColorSchemeRequest $request): RedirectResponse
    {
        $request->session()->put(
            ColorScheme::SESSION_KEY,
            ColorScheme::from($request->validated('color_scheme'))->value,
        );

        return back();
    }
}
