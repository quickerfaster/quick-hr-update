<?php

namespace App\Support;

/**
 * Single source of truth for classifying the current request host:
 * central domain, shared demo subdomain, tenant subdomain, or unknown.
 *
 * Used by ResolveTenant, RedirectTenantHome, EnsureCompanyOnboarded,
 * FortifyServiceProvider and the onboarding checklist widget so host parsing
 * does not drift between them.
 */
class TenantHost
{
    /**
     * Whether the host is the central (marketing/platform) domain.
     *
     * Central = localhost, loopback/IPs, the configured app domain (and its
     * www variant), TENANCY_CENTRAL_DOMAINS entries, or the APP_URL host.
     */
    public static function isCentral(?string $host = null): bool
    {
        $host = $host ?: request()->getHost();

        // Localhost and IP addresses are always central
        if ($host === 'localhost' || $host === '127.0.0.1' || filter_var($host, FILTER_VALIDATE_IP)) {
            return true;
        }

        $appDomain = (string) config('tenancy.app_domain', '');

        if ($appDomain !== '' && ($host === $appDomain || $host === 'www.' . $appDomain)) {
            return true;
        }

        $centralDomains = array_merge(
            config('tenancy.central_domains', []),
            [parse_url(config('app.url'), PHP_URL_HOST)],
        );

        return in_array($host, array_filter($centralDomains), true);
    }

    /**
     * First host label (the subdomain), or null when there is no subdomain.
     * e.g. "acme.widelyhr.com" → "acme".
     */
    public static function subdomain(?string $host = null): ?string
    {
        $host = $host ?: request()->getHost();
        $parts = explode('.', $host);

        return count($parts) < 2 ? null : $parts[0];
    }

    /**
     * Whether the host is the shared demo subdomain (config: tenancy.demo_subdomain).
     */
    public static function isDemo(?string $host = null): bool
    {
        $demo = config('tenancy.demo_subdomain');

        if (! $demo) {
            return false;
        }

        return self::subdomain($host) === $demo;
    }

    /**
     * Whether the host is (or is a subdomain of) the configured app domain,
     * e.g. widelyhr.com or acme.widelyhr.com.
     */
    public static function isUnderAppDomain(?string $host = null): bool
    {
        $host = $host ?: request()->getHost();
        $appDomain = (string) config('tenancy.app_domain', '');

        if ($appDomain === '') {
            return false;
        }

        return $host === $appDomain || str_ends_with($host, '.' . $appDomain);
    }

    /**
     * Absolute URL on the central domain (used to send tenant-host visitors to
     * the marketing pages that live on the central domain).
     */
    public static function centralUrl(string $path = '/'): string
    {
        $appUrl = (string) config('app.url');
        $scheme = request()->getScheme() ?: (parse_url($appUrl, PHP_URL_SCHEME) ?: 'https');
        $domain = (string) (config('tenancy.app_domain') ?: parse_url($appUrl, PHP_URL_HOST));

        $port = '';
        if (app()->environment('local') && ($localPort = parse_url($appUrl, PHP_URL_PORT))) {
            $port = ':' . $localPort;
        }

        return rtrim("{$scheme}://{$domain}{$port}", '/') . '/' . ltrim($path, '/');
    }
}
