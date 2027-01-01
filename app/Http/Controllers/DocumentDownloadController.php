<?php

namespace App\Http\Controllers;

use App\Modules\Hr\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use QuickerFaster\UILibrary\Models\Document;

/**
 * Serves sensitive HR documents (employee documents, leave/loan supporting
 * files, policy documents) from the private `documents` disk.
 *
 * Access requires authentication AND authorization: a platform/HR admin in the
 * tenant, or the employee the document belongs to. Replaces the previous
 * public-by-URL access (asset('storage/...')).
 */
class DocumentDownloadController extends Controller
{
    public function show(Request $request, Document $document)
    {
        $user = $request->user();

        abort_unless($user && $this->canAccess($user, $document), 403, 'You do not have permission to view this document.');

        $diskName = $document->disk ?: 'documents';

        // Legacy documents uploaded before the private disk move live on the
        // `public` disk. Serve those from wherever the record says it lives.
        $disk = Storage::disk($diskName);

        abort_unless(
            ! empty($document->file_path) && $disk->exists($document->file_path),
            404,
            'File not found.'
        );

        return $disk->download(
            $document->file_path,
            $document->file_name ?: basename($document->file_path)
        );
    }

    /**
     * Platform/HR admins can view any document in their tenant; otherwise only
     * the employee the document belongs to.
     */
    protected function canAccess($user, Document $document): bool
    {
        if (method_exists($user, 'hasAnyRole') && $user->hasAnyRole([
            'super_admin',
            'company_admin',
            'hr_manager',
            'hr_officer',
            'payroll_officer',
            'recruiter',
        ])) {
            return true;
        }

        $employee = Employee::query()->where('user_id', $user->id)->first()
            ?? (! empty($user->email) ? Employee::query()->where('email', $user->email)->first() : null);

        if (! $employee) {
            return false;
        }

        if ($document->documentable_type === Employee::class
            && (int) $document->documentable_id === (int) $employee->getKey()) {
            return true;
        }

        $documentable = $document->documentable;

        return $documentable && (int) ($documentable->employee_id ?? 0) === (int) $employee->getKey();
    }
}
