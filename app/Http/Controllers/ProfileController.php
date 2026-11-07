<?php

namespace App\Http\Controllers;

use App\Enums\ColorScheme;
use App\Http\Requests\UpdateProfileRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ProfileController extends Controller
{
    /**
     * Update the name, surname, phone, email address, saved color scheme and language of the signed in user.
     *
     * The saved color scheme applies at once, so the choice of the toggle in the navigation is cleared. The new
     * language applies at once too, so the confirmation is already written in it.
     */
    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());
        $request->session()->forget(ColorScheme::SESSION_KEY);

        app()->setLocale($request->user()->locale->value);

        Inertia::flash('success', __('flash.profile.updated'));

        return back();
    }
}
