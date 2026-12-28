<?php

namespace App\Models\Sso;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma entrada na Plataforma pelo login do Lara (SSO, 28/12/2026). Gravar e
 * revogar só pelo App\Services\Sso\SsoBroker.
 *
 * @property string $sid
 * @property int $user_id
 * @property ?string $session_id
 */
class SsoSession extends Model
{
    use MassPrunable;

    protected $fillable = [
        'sid', 'user_id', 'session_id', 'code_hash', 'code_expires_at',
        'exchanged_at', 'last_checked_at', 'revoked_at', 'revoked_reason', 'ip',
    ];

    protected $hidden = ['code_hash', 'session_id'];

    protected function casts(): array
    {
        return [
            'code_expires_at' => 'datetime',
            'exchanged_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    /** Saídas e códigos nunca trocados somem depois de 30 dias (model:prune). */
    public function prunable(): Builder
    {
        return static::query()->where(function (Builder $q) {
            $q->whereNotNull('revoked_at')->orWhereNull('exchanged_at');
        })->where('created_at', '<', now()->subDays(30));
    }
}
