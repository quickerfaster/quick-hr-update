<?php

namespace App\Http\Controllers;

use App\Models\Refund;
use App\Models\User;
use App\Notifications\RefundApprovalRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RefundController
{
    /**
     * Initiate a refund (billing_admin or platform_admin).
     */
    public function store(Request $request)
    {
        $request->validate([
            'invoice_id' => 'nullable|exists:invoices,id',
            'amount' => 'required|numeric|min:0.01',
            'reason' => 'required|string|max:500',
        ]);

        $refund = Refund::create([
            'invoice_id' => $request->invoice_id,
            'amount' => $request->amount,
            'reason' => $request->reason,
            'status' => Refund::STATUS_PENDING,
            'requested_by' => Auth::id(),
        ]);

        // If amount is within threshold, auto-approve
        if (!$refund->requiresApproval()) {
            $refund->update([
                'status' => Refund::STATUS_APPROVED,
                'approved_at' => now(),
            ]);
            // In production, trigger Paystack refund API here
        } else {
            // Notify super_admins for approval
            $superAdmins = User::role('super_admin')->get();
            foreach ($superAdmins as $admin) {
                $admin->notify(new RefundApprovalRequest($refund));
            }
        }

        return redirect()->back()->with('success',
            $refund->requiresApproval()
                ? 'Refund submitted for approval.'
                : 'Refund approved and processing.'
        );
    }

    /**
     * Approve a pending refund (super_admin only).
     */
    public function approve(int $id)
    {
        $refund = Refund::findOrFail($id);

        if (!$refund->isPending()) {
            return redirect()->back()->with('error', 'Refund is not pending approval.');
        }

        $refund->update([
            'status' => Refund::STATUS_APPROVED,
            'approved_by' => Auth::id(),
            'approved_at' => now(),
        ]);

        // In production, trigger Paystack refund API here

        return redirect()->back()->with('success', 'Refund approved.');
    }

    /**
     * Reject a pending refund.
     */
    public function reject(int $id)
    {
        $refund = Refund::findOrFail($id);

        if (!$refund->isPending()) {
            return redirect()->back()->with('error', 'Refund is not pending approval.');
        }

        $refund->update(['status' => Refund::STATUS_REJECTED]);

        return redirect()->back()->with('success', 'Refund rejected.');
    }
}
