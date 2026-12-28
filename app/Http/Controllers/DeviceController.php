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
        // Se busca solo entre las propias: una sesión ajena responde igual que una inexistente.
        $device = AuthSession::where('user_id', $request->user()->id)->findOrFail($session);

        $this->tokens->revokeSession($device, 'closed_by_user');
        $this->account->recordRevokedSessions($request->user(), $request, ['session' => $device->id]);

        if ($device->is($request->attributes->get('auth_session'))) {
            $this->tokens->forgetCookies();
            $request->session()->invalidate();

            return redirect()->route('login');
        }

        return redirect()->route('account.devices.index')->with('status', 'Sesión cerrada.');
    }

    public function destroyOthers(Request $request): RedirectResponse
    {
        $count = $this->tokens->revokeAllSessions($request->user(), 'closed_by_user', $request->attributes->get('auth_session')->id);

        if ($count > 0) {
            $this->account->recordRevokedSessions($request->user(), $request, ['cantidad' => $count]);
        }

        return redirect()->route('account.devices.index')->with('status', 'Se cerraron las demás sesiones.');
    }
}
