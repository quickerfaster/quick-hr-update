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
     */
    public static function getNextAvailable(): ?self
    {
        return static::where('status', 'available')->first();
    }

    /**
     * Count available databases in the pool.
     */
    public static function availableCount(): int
    {
        return static::where('status', 'available')->count();
    }
}
