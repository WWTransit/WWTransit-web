<?php

namespace App\Http\Controllers\Account;

use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Illuminate\Validation\ValidationException;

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
        $request->validate([
            'code' => ['required', 'string'],
        ]);

        try {
            $confirm($request->user(), $request->code);
        } catch (ValidationException $e) {
            return redirect()->route('account.security')
                ->withErrors(['code' => __('The provided two factor authentication code was invalid.')]);
        }

        return redirect()->route('account.security');
    }
}
