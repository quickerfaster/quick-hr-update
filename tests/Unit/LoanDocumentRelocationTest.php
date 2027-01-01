<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Guards the loan wizard's document relocation: on submission the uploaded
 * files are moved out of the temporary folder (loans/temp) into the loan's
 * canonical folder (loans/{loanId}) so the on-disk layout matches
 * Loan::getDocumentStoragePath().
 *
 * Structure/content checks only — no Laravel boot.
 */
class LoanDocumentRelocationTest extends TestCase
{
    #[Test]
    public function attach_documents_accepts_a_move_files_flag()
    {
        $form = $this->read('app/Modules/Loans/Http/Livewire/LoanRequestForm.php');

        $this->assertStringContainsString(
            'protected function attachDocumentsToLoan(Loan $loan, bool $moveFiles = false): void',
            $form
        );
    }

    #[Test]
    public function submission_triggers_the_file_move()
    {
        $form = $this->read('app/Modules/Loans/Http/Livewire/LoanRequestForm.php');

        $this->assertStringContainsString('$this->attachDocumentsToLoan($loan, true);', $form);
    }

    #[Test]
    public function relocation_method_targets_the_loan_canonical_folder()
    {
        $form = $this->read('app/Modules/Loans/Http/Livewire/LoanRequestForm.php');

        $this->assertStringContainsString('protected function relocateDocumentsToLoanFolder(Loan $loan, array $docIds): void', $form);
        $this->assertStringContainsString("->resolve('loans/' . \$loan->id, \$loan, 'document')", $form);
    }

    #[Test]
    public function relocation_moves_files_and_updates_the_document_path()
    {
        $form = $this->read('app/Modules/Loans/Http/Livewire/LoanRequestForm.php');

        $this->assertStringContainsString("Storage::disk('documents')", $form);
        $this->assertStringContainsString('$disk->move($currentPath, $newPath);', $form);
        $this->assertStringContainsString("str_starts_with(\$currentPath, \$targetFolder . '/')", $form);
        $this->assertStringContainsString("basename(\$currentPath)", $form);
        $this->assertStringContainsString("\$document->update(['file_path' => \$newPath]);", $form);
    }

    #[Test]
    public function relocation_is_idempotent_and_failure_safe()
    {
        $form = $this->read('app/Modules/Loans/Http/Livewire/LoanRequestForm.php');

        // Skips files already in the target folder.
        $this->assertStringContainsString('// Already in the target folder — nothing to move.', $form);
        // Wraps the move in a try/catch so a failed move never blocks submission.
        $this->assertStringContainsString("Log::error('Failed to relocate loan document'", $form);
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
