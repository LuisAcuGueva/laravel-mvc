<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\Auth\TokenService;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, LogsActivity, Notifiable;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    protected $attributes = ['status' => self::STATUS_ACTIVE, 'token_version' => 1];

    /**
     * Cambiar la contraseña o desactivar al usuario invalida sus tokens y cierra sus sesiones,
     * se haga desde donde se haga (siempre que se guarde a través del modelo).
     */
    protected static function booted(): void
    {
        static::updating(function (User $user): void {
            if ($user->endsSessions()) {
                $user->token_version++;
            }
        });

        static::updated(function (User $user): void {
            if ($user->wasChanged('password') || $user->wasChanged('status') && $user->status !== self::STATUS_ACTIVE) {
                app(TokenService::class)->revokeAllSessions(
                    $user,
                    $user->wasChanged('password') ? 'password_changed' : 'user_deactivated',
                );
            }
        });
    }

    private function endsSessions(): bool
    {
        return $this->isDirty('password') || $this->isDirty('status') && $this->status !== self::STATUS_ACTIVE;
    }

    /** Lista cerrada: la contraseña y los tokens nunca deben llegar a la auditoría. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('users')
            ->logOnly(['name', 'email', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'token_version' => 'integer',
            'last_login_at' => 'datetime',
        ];
    }

    /** En minúsculas: SQLite y PostgreSQL distinguen mayúsculas al comparar. */
    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => $value === null ? null : Str::lower($value));
    }
}
