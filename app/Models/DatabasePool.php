<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DatabasePool extends Model
{
    protected $table = 'database_pool';

    protected $fillable = ['database_name', 'status', 'company_id', 'assigned_at'];

    protected $casts = ['assigned_at' => 'datetime'];

    public function isAvailable(): bool
    {
        return $this->status === 'available';
    }

    /**
     * The company this database is assigned to (null when available).
     */
    public function company()
    {
        return $this->belongsTo(\App\Modules\Hr\Models\Company::class, 'company_id');
    }

    /**
     * Get the next available database from the pool.
     *
     * Uses lockForUpdate() to prevent race conditions when two signups
     * are provisioned simultaneously. Without the lock, both jobs could
     * read the same row as "available" before either marks it "assigned",
     * causing two companies to share one database.
     */
    public static function getNextAvailable(): ?self
    {
        return static::where('status', 'available')
            ->lockForUpdate()
            ->first();
    }

    /**
     * Count available databases in the pool.
     */
    public static function availableCount(): int
    {
        return static::where('status', 'available')->count();
    }

    /**
     * Count assigned databases in the pool.
     */
    public static function assignedCount(): int
    {
        return static::where('status', 'assigned')->count();
    }

    /**
     * Suggest the next N unused database names (client_001, client_002, ...).
     *
     * Used by the pool UI to generate CREATE DATABASE SQL for the admin
     * to run in phpMyAdmin — cPanel MySQL users typically lack the
     * CREATE DATABASE privilege, so the app cannot create them itself.
     */
    public static function suggestNextNames(int $count): array
    {
        $existing = static::pluck('database_name')->all();

        $names = [];
        $i = 1;

        while (count($names) < $count && $i <= 9999) {
            $candidate = 'client_' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);

            if (!in_array($candidate, $existing, true)) {
                $names[] = $candidate;
            }

            $i++;
        }

        return $names;
    }
}
