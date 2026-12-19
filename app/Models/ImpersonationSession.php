<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Audit trail for login-as impersonation sessions.
 *
 * Stored in the MAIN (central) database. Records every support staff
 * impersonation of a client user for compliance and security auditing.
 */
class ImpersonationSession extends Model
{
    protected $fillable = [
        'support_user_id',
        'target_user_id',
        'company_id',
        'token',
        'started_at',
        'ended_at',
        'pages_visited',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'pages_visited' => 'array',
    ];

    public function supportUser()
    {
        return $this->belongsTo(User::class, 'support_user_id');
    }

    public function targetUser()
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function isActive(): bool
    {
        return $this->ended_at === null;
    }

    /**
     * Find a valid, unused token. Tokens expire after 10 minutes.
     */
    public static function findValidToken(string $token): ?self
    {
        return static::where('token', $token)
            ->whereNull('ended_at')
            ->where('started_at', '>=', now()->subMinutes(10))
            ->first();
    }
}
