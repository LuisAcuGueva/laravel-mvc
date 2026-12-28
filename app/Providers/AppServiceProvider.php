<?php

namespace App\Providers;

use App\Models\Client;
use App\Models\User;
use App\Services\Auth\TokenService;
use App\Support\Audit\AuditContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(AuditContext::class);
    }

    public function boot(): void
    {
        Paginator::defaultView('partials.pagination');
        Password::defaults(fn () => Password::min(12)->mixedCase()->numbers());

        // La auditoría guarda 'client' y no App\Models\Client: sobrevive a un cambio de namespace.
        Relation::enforceMorphMap(['client' => Client::class, 'user' => User::class]);

        RateLimiter::for('login', function (Request $request): array {
            // Aún sin validar: puede llegar como lista.
            $email = $request->input('email');
            $email = is_string($email) ? Str::lower(trim($email)) : '';

            return [
                Limit::perMinute(5)->by("login:both:{$email}|{$request->ip()}"),
                Limit::perHour(15)->by("login:email:{$email}"),
                Limit::perMinute(30)->by("login:ip:{$request->ip()}"),
            ];
        });

        // Frena a quien tenga una sesión robada y quiera adivinar la contraseña actual.
        RateLimiter::for('password', fn (Request $request) => Limit::perMinute(5)->by('password:'.$request->user()?->id));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));

        // Falla al desplegar y no en el primer login. En consola no: rompería composer install.
        if ($this->app->isProduction() && ! $this->app->runningInConsole()) {
            $this->app->make(TokenService::class);
        }
    }
}
