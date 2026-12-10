<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SignupRequest extends Model
{
    protected $fillable = [
        'plan_id', 'company_name', 'subdomain',
        'company_email', 'company_phone',
        'admin_name', 'admin_email', 'admin_password',
        'status', 'notes',
    ];

    protected $casts = [
        'plan_id' => 'integer',
    ];

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}
