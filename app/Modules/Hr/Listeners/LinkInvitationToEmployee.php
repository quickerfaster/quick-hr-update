<?php

namespace App\Modules\Hr\Listeners;

use App\Listeners\SyncUserToTenantDatabase;
use QuickerFaster\UILibrary\Events\Invitations\InvitationAccepted;
use App\Modules\Hr\Services\HrInvitationService;
use Illuminate\Support\Facades\Log;

class LinkInvitationToEmployee
{
    public function __construct(
        protected HrInvitationService $hrInvitationService
    ) {}

    /**
     * When an Invitation is accepted, attempt auto-linking to the employee
     * and sync the user to the tenant database.
     *
     * Listens for InvitationAccepted (fired by InvitationService::accept())
     * rather than DataTableRecordSaved, because the accept flow uses direct
     * Eloquent updates and never dispatches DataTableRecordSaved.
     *
     * By the time this listener runs, InvitationService::accept() has already:
     *   1. Created/updated the user in the main database
     *   2. Set user->company_id from the invitation
     *   3. Assigned the role
     *
     * We sync the user to the tenant database so authentication works after
     * ResolveTenant switches the default connection to the tenant DB.
     */
    public function handle(InvitationAccepted $event): void
    {
        $invitation = $event->invitation;

        // Find the user that was just created/activated
        $userModel = config('auth.providers.users.model');
        $user = $userModel::where('email', $invitation->email)->first();

        if (! $user) {
            return;
        }

        // Link the user to their employee record
        $employee = $this->hrInvitationService->linkOnAccept($invitation, $user);

        // Sync the user to the tenant database so they can log in on the
        // tenant subdomain. Use the user's company_id (set by
        // InvitationService::accept()) or fall back to the employee's.
        $companyId = $user->company_id
            ?? $employee->company_id
            ?? $invitation->company_id;

        if ($companyId) {
            SyncUserToTenantDatabase::sync($user, (int) $companyId);
        } else {
            Log::warning('LinkInvitationToEmployee: Cannot sync user — no company_id available', [
                'user_id' => $user->id,
                'invitation_id' => $invitation->id,
            ]);
        }
    }
}
