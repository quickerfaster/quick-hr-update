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
}
