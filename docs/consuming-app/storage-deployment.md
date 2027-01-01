# Storage & File Upload Deployment (cPanel)

> **Update (2026-12-31) — new WidelyHR layout:** the old `agriwatts`/`quick_hr`
> paths below are legacy. The current cPanel deployment uses `/home/quickerf/widelyhr`
> (production) and `/home/quickerf/widelyhr_staging` (staging) as app sync targets,
> with repository clones in `/home/quickerf/repos/widelyhr` and
> `/home/quickerf/repos/widelyhr_staging`, and separate docroots under
> `public_html/{widelyhr.com,_wildcard_.widelyhr.com,demo.widelyhr.com,staging.widelyhr.com}`.
> `.cpanel.yml` (separate-repo + clean sync) creates `$DOCROOT/storage → $DEPLOYPATH/storage/app/public`
> and **copies** every top-level entry of `$DEPLOYPATH/public` (`vendor`, `downloads`,
> `images`, `favicon.ico`, `robots.txt`, `build`, …) into the docroot, plus copies
> `public/vendor/ui-library/assets` → `$DOCROOT/assets` and
> `public/vendor/ui-library/bootstrap` → `$DOCROOT/bootstrap` for legacy layouts.
> Copying is required for the static asset trees because LiteSpeed returned Laravel
> 404s for symlinked `vendor`/`assets`/`bootstrap` links even with valid targets.
> `storage` remains a symlink for runtime uploads.
> See `docs/project/cpanel-deployment-readiness.md` §6–§7. The scripts in
> `scripts/` are kept as legacy diagnostics.

## Problem
On the live server, uploaded document links rendered but returned no file. Root cause: the `storage/app/public` directory structure and the document-root `storage` symlink were missing.

## Server layout
The app is **not** served from the Laravel `public/` directory. From the document root `index.php`:

```
Document root:  /home/quickerf/public_html/agriwatts.quickerfaster.com/
Laravel app:    /home/quickerf/quick_hr/
```

`asset('storage/...')` resolves against the document root, so the symlink must live in the document root — not in `quick_hr/public/`.

```
/home/quickerf/public_html/agriwatts.quickerfaster.com/storage
    → /home/quickerf/quick_hr/storage/app/public
```

## Fix (already applied to `.cpanel.yml`)
[`.cpanel.yml`](../.cpanel.yml) now:

1. Exports `DOCROOT` pointing to the document root.
2. Creates `$DEPLOYPATH/storage/app/public/uploads/{hr.document,hr.employee_profile}`, `$DEPLOYPATH/storage/app/public/documents`, and `$DEPLOYPATH/storage/app/private/livewire-tmp` (Livewire temporary uploads).
3. Creates the symlink `$DOCROOT/storage → $DEPLOYPATH/storage/app/public` if missing.

The deploy script already preserves `storage/` and `.cpanel.yml` across deploys.

## Tenant-scoped upload paths
All public uploads are prefixed with the tenant database, company and employee:

```
tenants/{database_name}/companies/{company_id}-{subdomain}/employees/{employee_id}-{employee_number}/uploads/{configKey}/...
tenants/{database_name}/companies/{company_id}-{subdomain}/employees/{employee_id}-{employee_number}/documents/...
```

- Immutable keys: `database_name`, `company_id`, `employee_id`.
- Human-readable suffixes: `subdomain`, `employee_number` (optional; safe if renamed).
- `App\Support\TenantStoragePath` builds the path; `App\Support\TenantStoragePathResolver` implements the library `StoragePathResolver` contract (registered in `AppServiceProvider` and `config/ui-library.php`).
- The library's `DataTableForm`, `WizardForm`, `TempImageUploadController`, plus app `Step4Documents`, `LoanRequestForm`, and all `Documentable` models (`Employee`, `CompanyPolicy`, `LeaveRequest`, `Loan`) use the resolver. `LeaveDocumentUpload` goes through `DocumentEngine` → `LeaveRequest::getDocumentStoragePath()`, so leave supporting documents are covered too.
- The library passes form `fields`/`prefilledData` as resolver `context`, so admin-side uploads where `employee_id` is only in the form still get an employee segment; ESS uploads fall back to the authenticated user's employee record. Employee numbers are loaded by id and appended as `-{employee_number}`.
- `hr.document` and `employee-documents` map to the `documents/` base (not `uploads/hr.document`). Example ESS document:
  `tenants/{database}/companies/{company_id}-{subdomain}/employees/{employee_id}-{employee_number}/documents/{file}`
  Example profile photo:
  `tenants/{database}/companies/{company_id}-{subdomain}/employees/{employee_id}-{employee_number}/uploads/hr.employee_profile/{file}`
- **Loan wizard temp → final move:** the loan request wizard uploads supporting documents to `loans/temp/` (the loan record does not exist yet). On submission, `LoanRequestForm::relocateDocumentsToLoanFolder()` moves each file into the loan's canonical folder `loans/{loanId}/` and updates `Document.file_path`, so the on-disk layout matches `Loan::getDocumentStoragePath()`. Drafts keep their files in `loans/temp/` until the request is finalised. The move is idempotent (files already in the target folder are skipped) and failure-safe (a failed move is logged and never blocks submission).
- Existing files uploaded before this change keep working at their old paths; new uploads use the prefixed layout. Production has no files yet.
- **Tenant-prefixed private disk (`imports/` / `exports/`):** the library's private working files now go through `StoragePath::privatePath()` → `tenants/{database_name}/private/imports/...` and `.../exports/...` (via an optional `privatePrefix()` method on the resolver, detected with `method_exists` so it stays backward compatible). Covered files: library `ImportForm`, `ProcessImportChunk`, `RecentImports`, `GenerateExport`, `ExportChunk`, `FinalizeExportZip`, `RecentExports`, `ExportController`. Previously these shared `storage/app/private/imports|exports` across tenants. CSV bulk-invite uploads are parsed from Livewire temp files and not persisted.

## Public storage serving fallback (LiteSpeed/cPanel)
On this host LiteSpeed does **not** follow the docroot `storage` symlink (the same reason the `vendor` asset symlinks returned 404). Uploads are still written to `storage/app/public/...`, but `asset('storage/...')` URLs would 404.

The app now serves them itself:

- [`config/filesystems.php`](../config/filesystems.php) sets the `local` disk `'serve' => false` so Laravel's built-in `storage/{path}` route (which points at `storage/app/private`) cannot shadow public files.
- [`routes/web.php`](../routes/web.php) registers `GET /storage/{path}` (`storage.public`) which serves files from `Storage::disk('public')` with path-traversal protection. It is registered before the module catch-all route.
- The docroot `storage` symlink remains the primary path when the web server follows it; the route is the fallback.

If uploads still fail:
- Check `storage/app/public` and `storage/app/private/livewire-tmp` exist and are writable.
- Raise PHP limits in cPanel → MultiPHP INI Editor (`upload_max_filesize` ≥ 20M, `post_max_size` ≥ 25M, `memory_limit` ≥ 256M) — the default 2M upload limit rejects larger profile photos/documents.
- Check `storage/logs/laravel.log` for Livewire/upload errors.
- `scripts/storage-setup.php` is legacy (wrong base path) and is **not** needed.

## Sensitive HR documents (private disk + authorised URLs)

Employee documents, leave/loan supporting files and policy documents are **no
longer public-by-URL**:

- They are stored on the private **`documents`** disk (`storage/app/documents`,
  configured in [`config/filesystems.php`](../config/filesystems.php)) — NOT on
  the web-served `public` disk.
- `config('ui-library.documents.disk')` defaults to `documents`, and the
  app upload sites (`Step4Documents`, `LoanRequestForm`) store there too.
- They are served only through the authenticated + authorised route
  `GET /documents/{document}/file` (`documents.file` →
  [`DocumentDownloadController`](../app/Http/Controllers/DocumentDownloadController.php)):
  - platform/HR admins in the tenant (`super_admin`, `company_admin`,
    `hr_manager`, `hr_officer`, `payroll_officer`, `recruiter`), or
  - the employee the document belongs to (matched by `user_id` / email).
- UI links (`Step4Documents::getFileUrl`, `LeaveDocumentUpload::getFileUrl`,
  `loan-detail.blade.php`) build the `documents.file` route instead of
  `asset('storage/...')`.
- **Legacy documents** uploaded before this change keep `disk = 'public'`; the
  controller serves them from their recorded disk, so they still work. New
  uploads are private.
- The deploy creates `storage/app/documents` in the storage skeleton.
- **Not moved to the private disk:** profile pictures (`employee_profile.photo`,
  `hr.employee_profile` uploads) — the clock/kiosk API needs public URLs and
  they are lower-sensitivity. Livewire temp uploads and `TempImageUploadController`
  crops also remain on the public disk.

## Important: manual server update
The server's `.cpanel.yml` is preserved during deploys, so after editing the repo copy you must manually copy the updated file to the server (`/home/quickerf/quick_hr/.cpanel.yml`).

## One-time diagnostics / fix scripts
Kept in [`scripts/`](../scripts/):

- `storage-check.php` — diagnose symlink, directories, and file presence.
- `storage-setup.php` — legacy first attempt (wrong base path; superseded).
- `storage-fix.php` — correct auto-detecting fix that reads `index.php` to find the Laravel base.

To use: copy the script to the document root, open it in the browser, then delete it.

## Uploaded files are not in git
`storage/app/public/` is gitignored. After a fresh deploy, the files themselves must be either:

- copied from local: `scp -r storage/app/public/uploads/* user@server:.../storage/app/public/uploads/`, or
- re-uploaded through the application.
