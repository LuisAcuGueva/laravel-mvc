<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdatePasswordRequest;
use App\Services\Auth\AccountService;
use Illuminate\Http\JsonResponse;

class PasswordController extends Controller
{
    /** Todos los tokens anteriores dejan de valer: la app debe guardar el par de la respuesta. */
    public function update(UpdatePasswordRequest $request, AccountService $account): JsonResponse
    {
        $pair = $account->changePassword($request->user(), $request->validated('password'), $request);

        return response()->json(['data' => $pair->toArray()])->header('Cache-Control', 'no-store, private');
    }
}
