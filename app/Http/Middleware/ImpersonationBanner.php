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

        if ($sessionId) {
            $session = ImpersonationSession::find($sessionId);

            if ($session && $session->isActive()) {
                view()->share('impersonation_active', true);
                view()->share('impersonation_support_user_id', $session->support_user_id);
                view()->share('impersonation_target_user_id', $session->target_user_id);
            }
        }

        return $next($request);
    }
}
