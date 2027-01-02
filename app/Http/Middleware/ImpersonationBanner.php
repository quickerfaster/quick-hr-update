<?php

namespace App\Http\Middleware;

use App\Models\ImpersonationSession;
use Closure;
use Illuminate\Http\Request;

/**
 * Injects impersonation banner data into views when the current
 * session is an active impersonation session.
 *
 * Registered in bootstrap/app.php as a global web middleware so
 * the banner renders on every page during an impersonated session.
 */
class ImpersonationBanner
{
    public function handle(Request $request, Closure $next)
    {
        $sessionId = session()->get('impersonation_session_id');
        $session = $sessionId ? ImpersonationSession::find($sessionId) : null;
        $active = $session && $session->isActive();

        if ($active) {
            view()->share('impersonation_active', true);
            view()->share('impersonation_support_user_id', $session->support_user_id);
            view()->share('impersonation_target_user_id', $session->target_user_id);
        }

        $response = $next($request);

        // The library layout has no banner slot, so inject the banner into the
        // rendered HTML response. Only full HTML responses are touched (never
        // Livewire JSON, redirects, or file downloads).
        if ($active) {
            $this->injectBanner($response);
        }

        return $response;
    }

    /**
     * Prepend the impersonation banner just after the opening <body> tag.
     */
    protected function injectBanner($response): void
    {
        if (! $response instanceof \Illuminate\Http\Response) {
            return;
        }

        $contentType = (string) $response->headers->get('Content-Type');

        if ($contentType !== '' && ! str_contains($contentType, 'text/html')) {
            return;
        }

        $content = (string) $response->getContent();

        if ($content === '' || stripos($content, '<body') === false) {
            return;
        }

        $banner = view('components.impersonation-banner')->render();

        if ($banner === '') {
            return;
        }

        $bodyPos = stripos($content, '<body');
        $bodyEnd = strpos($content, '>', $bodyPos);

        if ($bodyEnd === false) {
            return;
        }

        $response->setContent(
            substr($content, 0, $bodyEnd + 1) . $banner . substr($content, $bodyEnd + 1)
        );
    }
}
