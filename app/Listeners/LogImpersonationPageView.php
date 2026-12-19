<?php

namespace App\Listeners;

use App\Models\ImpersonationSession;

/**
 * Logs each page visited during an impersonation session.
 *
 * Ideally hooked into a middleware or a listener for every request
 * during an impersonated session. Appends the current URL to the
 * pages_visited array on the ImpersonationSession record.
 */
class LogImpersonationPageView
{
    public static function log(string $url, ?int $sessionId): void
    {
        if (!$sessionId) {
            return;
        }

        $session = ImpersonationSession::find($sessionId);

        if (!$session || !$session->isActive()) {
            return;
        }

        $pages = $session->pages_visited ?? [];
        $pages[] = [
            'url' => $url,
            'time' => now()->toIso8601String(),
        ];

        // Keep only last 50 entries to avoid unbounded JSON growth
        if (count($pages) > 50) {
            $pages = array_slice($pages, -50);
        }

        $session->update(['pages_visited' => $pages]);
    }
}
