<?php

namespace App\Support;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;

/**
 * Tenant-aware filesystem helper that routes file operations to
 * tenant-specific directories.
 *
 * Each tenant gets its own subdirectory under the configured disk:
 *   storage/app/tenants/client_001/documents/...
 *   storage/app/tenants/client_002/exports/...
 *
 * Usage:
 *   $path = TenantStorage::put('documents/contract.pdf', $contents);
 *   $contents = TenantStorage::get('documents/contract.pdf');
 *   $url = TenantStorage::url('logos/company.png');
 *
 * Falls back to a 'central' directory when no tenant database is active.
 */
class TenantStorage
{
    /**
     * The disk to use for tenant storage.
     */
    protected static string $disk = 'local';

    /**
     * Get the tenant-specific path prefix.
     */
    public static function prefix(): string
    {
        $database = Config::get('database.connections.mysql.database');
        $tenantId = $database ?: 'central';
        $tenantId = preg_replace('/[^a-zA-Z0-9_-]/', '_', $tenantId);

        return 'tenants/' . $tenantId . '/';
    }

    /**
     * Store a file in the tenant's directory.
     */
    public static function put(string $path, mixed $contents, array $options = []): string|bool
    {
        $fullPath = static::prefix() . $path;
        Storage::disk(static::$disk)->put($fullPath, $contents, $options);

        return $fullPath;
    }

    /**
     * Get a file from the tenant's directory.
     */
    public static function get(string $path): ?string
    {
        return Storage::disk(static::$disk)->get(static::prefix() . $path);
    }

    /**
     * Check if a file exists in the tenant's directory.
     */
    public static function exists(string $path): bool
    {
        return Storage::disk(static::$disk)->exists(static::prefix() . $path);
    }

    /**
     * Delete a file from the tenant's directory.
     */
    public static function delete(string $path): bool
    {
        return Storage::disk(static::$disk)->delete(static::prefix() . $path);
    }

    /**
     * Get the URL for a file in the tenant's directory.
     */
    public static function url(string $path): string
    {
        return Storage::disk(static::$disk)->url(static::prefix() . $path);
    }

    /**
     * Get the full filesystem path for a tenant file.
     */
    public static function path(string $path): string
    {
        return Storage::disk(static::$disk)->path(static::prefix() . $path);
    }

    /**
     * Set the disk to use (default: 'local').
     */
    public static function useDisk(string $disk): void
    {
        static::$disk = $disk;
    }
}
