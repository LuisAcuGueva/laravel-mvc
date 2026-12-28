<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Único punto para cambiar roles: las tablas pivote no las detecta LogsActivity. */
class RoleService
{
    /** @param list<string> $roles */
    public function sync(User $user, array $roles): void
    {
        DB::transaction(function () use ($user, $roles): void {
            $old = $user->roles()->pluck('name')->sort()->values()->all();
            $user->syncRoles($roles);
            $new = $user->roles()->pluck('name')->sort()->values()->all();

            if ($old !== $new) {
                activity('auth')
                    ->performedOn($user)
                    ->withProperties(['old' => ['roles' => $old], 'attributes' => ['roles' => $new]])
                    ->event('roles_updated')
                    ->log('roles_updated');
            }
        });
    }
}
