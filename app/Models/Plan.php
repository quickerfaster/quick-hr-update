<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    /**
     * Plans are platform-level data — always read from the CENTRAL database
     * (see SignupRequest for why).
     */
    protected $connection = 'central';

    protected $fillable = [
        'name', 'slug', 'description',
        'price_monthly', 'price_yearly', 'price_per_employee', 'min_employees',
        'features', 'max_companies', 'max_employees',
        'has_payroll', 'has_biometric', 'has_kiosk',
        'is_active', 'sort_order',
    ];

    protected $casts = [
        'features' => 'json',
        'price_monthly' => 'decimal:2',
        'price_yearly' => 'decimal:2',
        'price_per_employee' => 'decimal:2',
        'min_employees' => 'integer',
        'is_active' => 'boolean',
        'has_payroll' => 'boolean',
        'has_biometric' => 'boolean',
        'has_kiosk' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order');
    }

    public function formattedMonthlyPrice(): string
    {
        if ($this->price_monthly == 0) {
            return 'Free';
        }
        return '₦' . number_format($this->price_monthly);
    }

    public function featureList(): array
    {
        return $this->features ?? [];
    }
}
