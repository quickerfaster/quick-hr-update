<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SignupRequest extends Model
{
    /**
     * Leads always live in the CENTRAL database. ResolveTenant switches the
     * default `mysql` connection to the tenant DB on subdomains, so without
     * this a demo/signup submitted on a tenant subdomain would be written to
     * the wrong database.
     */
    protected $connection = 'central';

    protected $fillable = [
        'plan_id', 'company_name', 'subdomain',
        'company_email', 'company_phone', 'employee_count',
        'admin_name', 'admin_email', 'admin_password',
        'status', 'source', 'converted_from_id', 'notes',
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

    /**
     * Status for demo requests that have been converted into signups.
     */
    public const STATUS_CONVERTED = 'converted';

    /**
     * Status while a request is claimed and its provisioning job is running.
     * Set atomically on approve/convert to block double-submits.
     */
    public const STATUS_PROCESSING = 'processing';

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * The demo request this signup was converted from (null for direct signups).
     */
    public function convertedFrom()
    {
        return $this->belongsTo(self::class, 'converted_from_id');
    }

    /**
     * Whether this signup was provisioned by staff from a demo request
     * (as opposed to a self-service trial signup where the user chose
     * their own password).
     */
    public function wasConvertedFromDemo(): bool
    {
        return $this->converted_from_id !== null;
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isProcessing(): bool
    {
        return $this->status === self::STATUS_PROCESSING;
    }

    public function isDemo(): bool
    {
        return $this->source === self::SOURCE_DEMO;
    }

    public function isSignup(): bool
    {
        return $this->source === self::SOURCE_SIGNUP;
    }

    public function isConverted(): bool
    {
        return $this->status === self::STATUS_CONVERTED;
    }

    /**
     * Convert this demo request into a full signup request and dispatch
     * the provisioning pipeline.
     *
     * Creates a NEW signup_request with source=signup, pre-filled from
     * this demo request. The original demo request is marked 'converted'
     * to preserve the audit trail (demo → converted → signup).
     *
     * @param int|null $planId        Plan chosen by the admin (defaults handled by caller)
     * @param string|null $plainPassword Plaintext password to hash and store
     *                                  (generated if not provided)
     */
    public function convertToSignup(?int $planId = null, ?string $plainPassword = null): self
    {
        $plainPassword = $plainPassword ?? \Illuminate\Support\Str::random(16);

        $signup = static::create([
            'plan_id' => $planId,
            'company_name' => $this->company_name,
            'subdomain' => $this->generateUniqueSubdomain($this->company_name),
            'company_email' => $this->company_email,
            'company_phone' => $this->company_phone,
            'employee_count' => $this->employee_count,
            'admin_name' => $this->admin_name,
            'admin_email' => $this->admin_email,
            'admin_password' => bcrypt($plainPassword),
            // Provisioning is dispatched immediately below, so mark it
            // 'processing' — otherwise it shows as an actionable pending
            // trial (with an Approve button) while it's already being built.
            'status' => self::STATUS_PROCESSING,
            'source' => self::SOURCE_SIGNUP,
            'converted_from_id' => $this->id,
            'notes' => "Converted from demo request #{$this->id}",
        ]);

        // Same tested pipeline as signup approval
        \App\Jobs\ProvisionAccount::dispatch($signup->id);

        // Preserve the audit trail — the demo request is now converted
        $this->update(['status' => self::STATUS_CONVERTED]);

        return $signup;
    }

    /**
     * Generate a unique subdomain from the company name.
     *
     * Checks both signup_requests and companies tables to avoid
     * collisions with existing or in-flight accounts.
     */
    protected function generateUniqueSubdomain(string $companyName): string
    {
        $base = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', trim($companyName)));
        $base = trim($base, '-') ?: 'company';

        $subdomain = $base;
        $i = 1;

        while (
            static::where('subdomain', $subdomain)->exists()
            || \Illuminate\Support\Facades\DB::table('companies')->where('subdomain', $subdomain)->exists()
        ) {
            $subdomain = $base . '-' . $i;
            $i++;
        }

        return $subdomain;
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
