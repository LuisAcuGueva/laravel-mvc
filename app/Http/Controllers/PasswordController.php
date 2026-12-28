<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePasswordRequest;
use App\Services\Auth\AccountService;
use App\Services\Auth\TokenService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class PasswordController extends Controller
{
    public function edit(): View
    {
        return view('account.password');
    }

    public function update(UpdatePasswordRequest $request, AccountService $account, TokenService $tokens): RedirectResponse
    {
        $tokens->queueCookies($account->changePassword($request->user(), $request->validated('password'), $request));
        $request->session()->regenerate();

        return redirect()->route('account.password.edit')
            ->with('status', 'Contraseña actualizada. Se cerraron tus otras sesiones.');
    }
}
