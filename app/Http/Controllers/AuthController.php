<?php

namespace App\Http\Controllers;

use App\Services\Auth\LoginService;
use App\Services\Auth\TokenService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        private readonly LoginService $logins,
        private readonly TokenService $tokens,
    ) {}

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->tokens->queueCookies($this->logins->login($request));
        $request->session()->regenerate(); // evita la fijación de sesión

        return redirect()->intended(route('clients.index'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->logins->logout($request);
        $this->tokens->forgetCookies();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
