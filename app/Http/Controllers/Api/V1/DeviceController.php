<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DeviceResource;
use App\Models\AuthSession;
use App\Services\Auth\AccountService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DeviceController extends Controller
{
    public function __construct(private readonly AccountService $account) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return DeviceResource::collection(
            AuthSession::active()->where('user_id', $request->user()->id)->latest('last_used_at')->get(),
        );
    }

    public function destroy(Request $request, string $session): Response
    {
        $this->account->closeSession($request->user(), $session, $request);

        return response()->noContent();
    }

    public function destroyOthers(Request $request): Response
    {
        $this->account->closeOtherSessions($request->user(), $request->attributes->get('auth_session')->id, $request);

        return response()->noContent();
    }
}
