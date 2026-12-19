<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Refund requests initiated by billing_admin.
 *
 * Refunds above the threshold (config: tenancy.refund_approval_threshold,
 * default ₦100,000) require super_admin approval.
 */
class Refund extends Model
{
    protected $fillable = [
        'invoice_id', 'amount', 'reason',
        'status', 'requested_by', 'approved_by',
        'approved_at', 'paystack_refund_code',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'approved_at' => 'datetime',
    ];

    public const STATUS_PENDING = 'pending_approval';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_PROCESSED = 'processed';

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function requiresApproval(): bool
    {
        $threshold = config('tenancy.refund_approval_threshold', 100000);
        return (float) $this->amount > (float) $threshold;
    }
}
