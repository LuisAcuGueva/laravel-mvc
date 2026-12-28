<?php

namespace App\Http\Controllers;

use App\Models\AuthSession;
use App\Services\Auth\AccountService;
use App\Services\Auth\TokenService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** "Mis dispositivos": las sesiones abiertas del usuario actual. */
class DeviceController extends Controller
{
    public function __construct(
        private readonly TokenService $tokens,
        private readonly AccountService $account,
    ) {}

    public function index(Request $request): View
    {
        return view('account.devices', [
            'sessions' => AuthSession::active()->where('user_id', $request->user()->id)->latest('last_used_at')->get(),
            'currentId' => $request->attributes->get('auth_session')->id,
        ]);
    }

    public function destroy(Request $request, string $session): RedirectResponse
    {
        $device = $this->account->closeSession($request->user(), $session, $request);

        if ($device->is($request->attributes->get('auth_session'))) {
            $this->tokens->forgetCookies();
            $request->session()->invalidate();

            return redirect()->route('login');
        }

        return redirect()->route('account.devices.index')->with('status', 'Sesión cerrada.');
    }

    public function destroyOthers(Request $request): RedirectResponse
    {
        $this->account->closeOtherSessions($request->user(), $request->attributes->get('auth_session')->id, $request);

        return redirect()->route('account.devices.index')->with('status', 'Se cerraron las demás sesiones.');
    }
}
