<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SignupRequest extends Model
{
    protected $fillable = [
        'plan_id', 'company_name', 'subdomain',
        'company_email', 'company_phone', 'employee_count',
        'admin_name', 'admin_email', 'admin_password',
        'status', 'source', 'notes',
    ];

    protected $casts = [
        'plan_id' => 'integer',
    ];

    /**
     * Valid source values for signup requests.
     */
    public const SOURCE_SIGNUP = 'signup';
    public const SOURCE_DEMO = 'demo';
    public const SOURCE_MANUAL = 'manual';

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isDemo(): bool
    {
        return $this->source === self::SOURCE_DEMO;
    }

    public function isSignup(): bool
    {
        return $this->source === self::SOURCE_SIGNUP;
    }

    /**
     * Get a human-readable label for the source.
     */
    public function sourceLabel(): string
    {
        return match ($this->source) {
            self::SOURCE_SIGNUP => 'Free Trial',
            self::SOURCE_DEMO => 'Demo Request',
            self::SOURCE_MANUAL => 'Manual',
            default => ucfirst($this->source ?? 'Unknown'),
        };
    }
}
