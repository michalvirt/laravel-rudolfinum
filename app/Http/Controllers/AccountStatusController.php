<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAccountStatusRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class AccountStatusController extends Controller
{
    /**
     * Enable or disable an account. Disabling signs that account out of its sessions.
     */
    public function update(UpdateAccountStatusRequest $request, User $account): RedirectResponse
    {
        $enabled = $request->boolean('is_enabled');

        abort_if(! $enabled && $account->is($request->user()), 403, __('flash.account.cannot_disable_self'));

        if ($enabled) {
            $account->forceFill(['is_enabled' => true])->save();

            Inertia::flash('success', __('flash.account.enabled', ['name' => $account->fullName()]));

            return back();
        }

        $account->forceFill([
            'is_enabled' => false,
            'remember_token' => Str::random(60),
        ])->save();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $account->id)
                ->delete();
        }

        Inertia::flash('success', __('flash.account.disabled', ['name' => $account->fullName()]));

        return back();
    }
}
