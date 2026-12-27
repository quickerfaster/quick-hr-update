<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Per-company status of a single "Getting Started" checklist task.
 *
 * Stored in the CENTRAL database (like companies.onboarding_completed) so the
 * checklist is available regardless of the active tenant database. Task
 * metadata (title, CTA, order, auto-detection) lives in config/onboarding.php.
 */
class CompanyOnboardingTask extends Model
{
    /**
     * Onboarding is tenant-level state keyed by company_id and resolved from
     * the central registry (see CompanyOnboardingChecklist), so always read and
     * write through the central connection.
     */
    protected $connection = 'central';

    protected $fillable = [
        'company_id',
        'task_key',
        'status',
        'completed_at',
        'skipped_at',
    ];

    protected $casts = [
        'completed_at' => 'datetime',
        'skipped_at' => 'datetime',
    ];

    public const STATUS_PENDING = 'pending';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_SKIPPED = 'skipped';

    public function isPending(): bool
    {
        return ! $this->isCompleted() && ! $this->isSkipped();
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isSkipped(): bool
    {
        return $this->status === self::STATUS_SKIPPED;
    }

    public function markCompleted(): self
    {
        $this->forceFill([
            'status' => self::STATUS_COMPLETED,
            'completed_at' => $this->completed_at ?? now(),
            'skipped_at' => null,
        ])->save();

        return $this;
    }

    public function markSkipped(): self
    {
        $this->forceFill([
            'status' => self::STATUS_SKIPPED,
            'skipped_at' => now(),
        ])->save();

        return $this;
    }

    public function reopen(): self
    {
        $this->forceFill([
            'status' => self::STATUS_PENDING,
            'completed_at' => null,
            'skipped_at' => null,
        ])->save();

        return $this;
    }
}
