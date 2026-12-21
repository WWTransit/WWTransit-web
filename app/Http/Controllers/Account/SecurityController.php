<?php

namespace App\Http\Controllers\Account;

use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;

class SecurityController extends Controller
{
    public function index(Request $request): View
    {
        return view('account.security');
    }

    public function enable(
    Request $request,
    EnableTwoFactorAuthentication $enable
    ): RedirectResponse {

        $user = $request->user();

        if (! $user->two_factor_secret) {
            $enable($user);
        }

        return redirect()->route('account.security');
    }

    public function confirm(
        Request $request,
        ConfirmTwoFactorAuthentication $confirm
    ): RedirectResponse {
        $user = $request->user();

        if (! $user->two_factor_secret) {
            return redirect()->route('account.security');
        }

        $confirm($user, $request->input('code'));

        return redirect()->route('account.security');
    }
}
