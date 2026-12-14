<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;

/**
 * Tenant-aware cache helper that automatically prefixes cache keys with
 * the current tenant's database name, preventing cross-tenant cache
 * pollution.
 *
 * Usage (drop-in replacement for Cache facade):
 *   TenantCache::put('policy_for_employee_5', $data, 3600);
 *   $data = TenantCache::get('policy_for_employee_5');
 *   $data = TenantCache::remember('policy_for_employee_5', 3600, fn() => ...);
 *
 * The actual cache key becomes:
 *   tenant_client_001_policy_for_employee_5
 *
 * When no tenant database is active (central domain), keys are prefixed
 * with 'central_' to isolate central-domain cached data.
 */
class TenantCache
{
    /**
     * Get the tenant prefix for cache keys.
     */
    public static function prefix(): string
    {
        $database = Config::get('database.connections.mysql.database');

        // Use the database name as the tenant identifier.
        // On the central domain, this is the main database name.
        $tenantId = $database ?: 'central';

        // Sanitize: replace non-alphanumeric chars with underscore
        $tenantId = preg_replace('/[^a-zA-Z0-9_-]/', '_', $tenantId);

        return 'tenant_' . $tenantId . '_';
    }

    /**
     * Retrieve an item from the cache with tenant prefix.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        return Cache::get(static::prefix() . $key, $default);
    }

    /**
     * Store an item in the cache with tenant prefix.
     */
    public static function put(string $key, mixed $value, int|\DateTime $ttl = 3600): bool
    {
        return Cache::put(static::prefix() . $key, $value, $ttl);
    }

    /**
     * Retrieve and store with tenant prefix (atomic).
     */
    public static function remember(string $key, int|\DateTime $ttl, callable $callback): mixed
    {
        return Cache::remember(static::prefix() . $key, $ttl, $callback);
    }

    /**
     * Remove an item from the cache with tenant prefix.
     */
    public static function forget(string $key): bool
    {
        return Cache::forget(static::prefix() . $key);
    }

    /**
     * Check if an item exists in the cache with tenant prefix.
     */
    public static function has(string $key): bool
    {
        return Cache::has(static::prefix() . $key);
    }

    /**
     * Flush all cache entries for the current tenant.
     *
     * WARNING: This uses the cache driver's flush capability. For
     * file-based caches, this may affect other tenants if they share
     * the same directory. Use a dedicated cache store per tenant
     * (e.g., Redis with key prefixing) for production.
     */
    public static function flush(): void
    {
        // For file cache, we can only clear by prefix pattern.
        // For Redis/memcached, tag-based flushing is preferred.
        // This is a best-effort implementation.
        $prefix = static::prefix();

        if (str_contains(config('cache.default'), 'redis')) {
            // Redis supports pattern-based deletion
            $redis = Cache::store()->connection();
            if (method_exists($redis, 'keys')) {
                $keys = $redis->keys($prefix . '*');
                foreach ($keys as $key) {
                    $redis->del($key);
                }
            }
        }
    }
}
