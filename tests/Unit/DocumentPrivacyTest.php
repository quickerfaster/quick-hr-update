<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Guards private document storage + authorised download.
 *
 * Structure/content checks only — no Laravel boot.
 */
class DocumentPrivacyTest extends TestCase
{
    #[Test]
    public function a_private_documents_disk_is_configured()
    {
        $filesystems = $this->read('config/filesystems.php');

        $this->assertStringContainsString("'documents' => [", $filesystems);
        $this->assertStringContainsString("storage_path('app/documents')", $filesystems);
        $this->assertStringContainsString("'serve' => false", $filesystems);
    }

    #[Test]
    public function document_engine_defaults_to_the_private_documents_disk()
    {
        $config = $this->read('config/ui-library.php');

        $this->assertStringContainsString("env('UI_LIBRARY_DOCUMENT_DISK', 'documents')", $config);
    }

    #[Test]
    public function authorised_document_route_is_registered_and_authenticated()
    {
        $routes = $this->read('routes/web.php');

        $this->assertStringContainsString("'/documents/{document}/file'", $routes);
        $this->assertStringContainsString('DocumentDownloadController::class', $routes);
        $this->assertStringContainsString("->name('documents.file')", $routes);
        $this->assertStringContainsString("->middleware(['web', 'auth'])", $routes);
    }

    #[Test]
    public function document_download_controller_enforces_authorisation()
    {
        $controller = $this->read('app/Http/Controllers/DocumentDownloadController.php');

        $this->assertStringContainsString('public function show(Request $request, Document $document)', $controller);
        $this->assertStringContainsString('canAccess($user, $document)', $controller);
        $this->assertStringContainsString("'super_admin'", $controller);
        $this->assertStringContainsString("'company_admin'", $controller);
        $this->assertStringContainsString('Employee::query()', $controller);
        // Serves from whatever disk the document record says (private for new
        // documents, public for legacy records).
        $this->assertStringContainsString("Storage::disk(\$diskName)", $controller);
    }

    #[Test]
    public function upload_sites_use_the_private_documents_disk()
    {
        $step4 = $this->read('app/Modules/Hr/Http/Livewire/Onboarding/Steps/Step4Documents.php');
        $this->assertStringContainsString("protected string \$disk = 'documents';", $step4);

        $loanForm = $this->read('app/Modules/Loans/Http/Livewire/LoanRequestForm.php');
        $this->assertStringContainsString("storeAs(\$folder, \$filename, 'documents')", $loanForm);
        $this->assertStringContainsString("'disk'              => 'documents'", $loanForm);
    }

    #[Test]
    public function document_links_use_the_authorised_route_not_public_storage()
    {
        $step4 = $this->read('app/Modules/Hr/Http/Livewire/Onboarding/Steps/Step4Documents.php');
        $this->assertStringContainsString("route('documents.file'", $step4);

        $leave = $this->read('app/Modules/Leave/Http/Livewire/LeaveDocumentUpload.php');
        $this->assertStringContainsString("route('documents.file'", $leave);

        $loanDetail = $this->read('app/Modules/Loans/Resources/views/livewire/loan-detail.blade.php');
        $this->assertStringContainsString("route('documents.file'", $loanDetail);
        $this->assertStringNotContainsString("asset('storage/' . \$doc->file_path)", $loanDetail);

        // Blade passes the document model (not the raw path) to the helper.
        $this->assertStringContainsString('$this->getFileUrl($doc)', $this->read('app/Modules/Hr/Resources/views/onboarding/steps/step4-documents.blade.php'));
        $this->assertStringContainsString('$this->getFileUrl($doc)', $this->read('app/Modules/Leave/Resources/views/livewire/leave-document-upload.blade.php'));
    }

    #[Test]
    public function deploy_creates_the_private_documents_directory()
    {
        $cpanel = $this->read('.cpanel.yml');

        $this->assertStringContainsString('storage/app/documents', $cpanel);
    }

    #[Test]
    public function datatable_file_field_uses_the_authorised_download_route()
    {
        $fileField = $this->readLibrary('src/Components/FieldTypes/FileField.php');

        $this->assertStringContainsString("config('ui-library.documents.download_route'", $fileField);
        $this->assertStringContainsString("getTable() === 'documents'", $fileField);
        $this->assertStringContainsString("route(\$downloadRoute, ['document' => \$record->id])", $fileField);

        $config = $this->read('config/ui-library.php');
        $this->assertStringContainsString("'download_route' => 'documents.file'", $config);
    }

    #[Test]
    public function datatable_form_stores_document_model_files_on_the_documents_disk()
    {
        $form = $this->readLibrary('src/Http/Livewire/DataTables/DataTableForm.php');

        $this->assertStringContainsString('isDocumentModel()', $form);
        $this->assertStringContainsString("config('ui-library.documents.disk', 'documents')", $form);
    }

    private function readLibrary(string $relativePath): string
    {
        $path = dirname($this->basePath(), 1) . '/ui-library/' . $relativePath;
        $this->assertFileExists($path);

        return file_get_contents($path);
    }

    private function basePath(): string
    {
        return dirname(__DIR__, 2);
    }

    private function read(string $relativePath): string
    {
        $path = $this->basePath() . '/' . $relativePath;
        $this->assertFileExists($path);

        return file_get_contents($path);
    }
}
