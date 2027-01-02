<?php

namespace App\Http\Controllers;

use App\Models\ImpersonationSession;
use App\Models\User;
use App\Support\PlatformRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ImpersonationController
{
    /**
     * Roles allowed to impersonate other users.
     */
    private const ALLOWED_CALLER_ROLES = ['super_admin', 'platform_admin', 'support_agent'];

    /**
     * Start an impersonation session.
     *
     * Creates an audit record in the main DB, generates a single-use
     * token, and redirects the support agent to the client's tenant
     * subdomain where they log in as the target user.
     */
    public function start(Request $request, int $targetUserId)
    {
        $caller = Auth::user();

        // ── 1. Caller role check ──
        if (!$caller || !$caller->hasAnyRole(self::ALLOWED_CALLER_ROLES)) {
            abort(403, 'You do not have permission to impersonate users.');
        }

        // ── 2. Target user lookup (main DB) ──
        $target = User::findOrFail($targetUserId);

        // ── 3. Target role check — never impersonate platform staff ──
        if ($target->hasAnyRole(PlatformRoles::ROLES)) {
            abort(403, 'Cannot impersonate platform staff.');
        }

        // ── 4. Get target's company for subdomain resolution ──
        $company = \App\Modules\Hr\Models\Company::find($target->company_id);

        if (!$company || empty($company->subdomain)) {
            abort(400, 'Target user has no associated company or subdomain.');
        }

        // ── 5. Create audit record ──
        $token = Str::random(64);

        ImpersonationSession::create([
            'support_user_id' => $caller->id,
            'target_user_id' => $target->id,
            'company_id' => $company->id,
            'token' => $token,
            'started_at' => now(),
        ]);

        Log::info('Impersonation started', [
            'support_user_id' => $caller->id,
            'target_user_id' => $target->id,
            'company_id' => $company->id,
        ]);

        // ── 6. Redirect to tenant subdomain with token ──
        // Build the tenant host from the configured app domain (TENANCY_APP_DOMAIN)
        // so staging (staging.widelyhr.com) and production (widelyhr.com) both
        // resolve correctly. Deriving the root domain from APP_URL by taking the
        // last two labels broke staging: staging.widelyhr.com → widelyhr.com,
        // which sent the support agent to the PRODUCTION tenant host.
        $scheme = $request->getScheme();
        $appDomain = (string) (config('tenancy.app_domain') ?: parse_url(config('app.url'), PHP_URL_HOST));

        $tenantUrl = "{$scheme}://{$company->subdomain}.{$appDomain}/impersonation/{$token}";

        return redirect()->away($tenantUrl);
    }

    /**
     * List client (non-platform) accounts with a "Login as" action.
     *
     * GET /system/accounts
     */
    public function accounts(Request $request)
    {
        $caller = Auth::user();

        if (!$caller || !$caller->hasAnyRole(self::ALLOWED_CALLER_ROLES)) {
            abort(403, 'You do not have permission to view accounts.');
        }

        $users = User::query()
            ->orderBy('name')
            ->limit(500)
            ->get()
            ->reject(fn (User $user) => $user->hasAnyRole(PlatformRoles::ROLES))
            ->values();

        return view('system.accounts', [
            'users' => $users,
        ]);
    }

    /**
     * Complete the impersonation on the tenant subdomain.
     *
     * Validates the token, logs in as the target user (from the tenant DB),
     * and flags the session for the impersonation banner.
     */
    public function login(Request $request, string $token)
    {
        // ── 1. Validate token from main DB ──
        $session = ImpersonationSession::findValidToken($token);

        if (!$session) {
            abort(403, 'Invalid or expired impersonation token.');
        }

        // ── 2. Log in as target user from the tenant database ──
        //    ResolveTenant has already switched the DB at this point,
        //    so find() queries the tenant DB.
        $targetUser = User::find($session->target_user_id);

        if (!$targetUser) {
            // Target user doesn't exist in this tenant DB — they were
            // never synced or were removed.
            abort(404, 'Target user not found in tenant database.');
        }

        Auth::login($targetUser);

        // ── 3. Flag the session for the banner ──
        session()->put('impersonation_session_id', $session->id);

        Log::info('Impersonation login complete', [
            'session_id' => $session->id,
            'target_user_id' => $session->target_user_id,
        ]);

        return redirect('/home');
    }

    /**
     * End an impersonation session.
     *
     * Logs out the target user, marks the session as ended, and
     * redirects the support agent back to the central domain.
     */
    public function end(Request $request)
    {
        $sessionId = session()->get('impersonation_session_id');

        if ($sessionId) {
            $session = ImpersonationSession::find($sessionId);
            if ($session && $session->isActive()) {
                $session->update(['ended_at' => now()]);
            }
        }

        Auth::logout();
        session()->invalidate();

        return redirect(config('app.url'));
    }
}
