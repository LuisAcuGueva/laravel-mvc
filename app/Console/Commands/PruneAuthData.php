<?php

namespace App\Console\Commands;

use App\Models\AuthSession;
use App\Models\RefreshToken;
use Illuminate\Console\Command;

class PruneAuthData extends Command
{
    private const KEEP_SESSIONS_DAYS = 90;

    protected $signature = 'auth:prune';

    protected $description = 'Borra los refresh tokens vencidos y las sesiones terminadas hace más de 90 días';

    public function handle(): int
    {
        // Los tokens usados que aún no vencen se conservan: delatan la reutilización.
        $tokens = RefreshToken::where('expires_at', '<', now())->delete();

        $limit = now()->subDays(self::KEEP_SESSIONS_DAYS);
        $sessions = AuthSession::where('revoked_at', '<', $limit)->orWhere('expires_at', '<', $limit)->delete();

        $this->info("Borrados: {$tokens} tokens y {$sessions} sesiones.");

        return self::SUCCESS;
    }
}
