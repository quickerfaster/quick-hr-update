<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Guards the DataTable import pipeline against the regression where an import
 * silently reported "0 records imported, 0 failed".
 *
 * Root cause chain (fixed):
 *   1. imports.file_path is stored RELATIVE to the `local` disk.
 *   2. ProcessImportChunk called filesize() on that relative path, which emits
 *      a PHP warning that Laravel converts into an ErrorException.
 *   3. The chunk's catch block marked the chunk failed with no row counts.
 *   4. finalizeIfComplete() only looked at failed_rows (still 0) and marked the
 *      import "completed" — so the user saw 0 imported / 0 failed and no error.
 */
class ImportPipelineTest extends TestCase
{
    #[Test]
    public function import_chunk_resolves_the_relative_path_before_filesize()
    {
        $job = $this->readLibrary('src/Jobs/ProcessImportChunk.php');

        // The stored path is relative to the `local` disk — resolve it first.
        $this->assertStringContainsString("Storage::disk('local')->path(", $job);
        $this->assertStringContainsString('is_file($absolutePath)', $job);

        // filesize() must never be handed the raw relative path.
        $this->assertStringNotContainsString('filesize($import->file_path)', $job);
        $this->assertStringContainsString('filesize($filePath)', $job);
    }

    #[Test]
    public function failed_chunks_are_not_finalized_as_a_successful_import()
    {
        $job = $this->readLibrary('src/Jobs/ProcessImportChunk.php');

        $this->assertStringContainsString('$hasErrors = $totalFailed > 0 || $failedChunks > 0 || !empty($allErrors);', $job);
        $this->assertStringContainsString("if (\$failedChunks > 0 && \$totalSuccessful === 0 && \$totalFailed === 0)", $job);
        $this->assertStringContainsString("\$newStatus = 'failed';", $job);

        // `errors` is an array-cast attribute: store the array, not json_encode().
        $this->assertStringContainsString("'errors' => \$allErrors,", $job);
        $this->assertStringNotContainsString("'errors' => json_encode(\$allErrors)", $job);
    }

    #[Test]
    public function process_import_does_not_double_encode_errors()
    {
        $job = $this->readLibrary('src/Jobs/ProcessImport.php');

        $this->assertStringNotContainsString('json_encode(', $job);
        $this->assertStringContainsString("'errors' => ['No data rows found in file.']", $job);
    }

    #[Test]
    public function import_modal_handles_completed_with_errors_and_shows_the_reason()
    {
        $component = $this->readLibrary('src/Http/Livewire/DataTables/ImportForm.php');
        $view = $this->readLibrary('src/Resources/views/livewire/data-tables/import-form.blade.php');

        $this->assertStringContainsString(
            "in_array(\$import->status, ['completed', 'completed_with_errors'], true)",
            $component
        );
        $this->assertStringContainsString('flattenImportErrors', $component);

        // The blade must render the messages, not just the counts.
        $this->assertStringContainsString("\$importResult['errors']", $view);
        $this->assertStringContainsString("data.status === 'completed_with_errors'", $view);
    }

    #[Test]
    public function relationship_columns_accept_a_primary_key_from_the_lookup_sheet()
    {
        $processor = $this->readLibrary('src/Services/Imports/ImportProcessor.php');

        $this->assertStringContainsString('if (! $related && is_numeric($value)) {', $processor);
        $this->assertStringContainsString('$relatedModel::query()->find($value)', $processor);
    }

    private function basePath(): string
    {
        return dirname(__DIR__, 2);
    }

    private function readLibrary(string $relativePath): string
    {
        $path = dirname($this->basePath(), 1) . '/ui-library/' . $relativePath;
        $this->assertFileExists($path);

        return file_get_contents($path);
    }
}
