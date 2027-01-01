<?php

namespace App\Modules\Hr\Models;

use QuickerFaster\UILibrary\Traits\HasCompanyScope;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use App\Modules\Hr\Models\Employee;

use Illuminate\Database\Eloquent\Model;

/**
 * HR-specific Document model for the DataTable-based admin document
 * management UI (Data/document.php).
 *
 * IMPORTANT: For onboarding document uploads, the library's
 * DocumentEngine uses QuickerFaster\UILibrary\Models\Document, NOT
 * this model. This model coexists on the same 'documents' table
 * only to serve the HR DataTable CRUD interface. The Employee
 * model's documents() MorphMany relationship (via HasDocuments trait)
 * always resolves to the library Document.
 *
 * The 'creating' boot hook bridges legacy form submissions where
 * the 'document' field held the file path and employee_id was the
 * primary linking column, mapping them to the polymorphic
 * documentable_type/documentable_id columns that the library expects.
 */
class Document extends Model
{
    use HasCompanyScope;
    use HasFactory;

    use SoftDeletes;




    protected $table = 'documents';



    public $timestamps = true;


    protected $fillable = [
        'company_id', 'employee_id', 'name', 'type', 'document', 'file_path', 'file_name',
        'uploaded_at', 'expiry_date', 'description',
        'documentable_type', 'documentable_id', 'visibility'
    ];

    protected $guarded = [

    ];

    protected $casts = [
        'uploaded_at' => 'date',
        'expiry_date' => 'date'
    ];

    protected $appends = [
        'file_icon',
    ];

    protected $attributes = [
        'visibility' => 'all',
    ];

    protected $dispatchesEvents = [

    ];

    /**
     * Validation rules for the model.
     */
    protected static $rules = [

    ];

    /**
     * Custom validation messages.
     */
    protected static $messages = [

    ];

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($document) {
            if (empty($document->documentable_type) && !empty($document->employee_id)) {
                $document->documentable_type = \App\Modules\Hr\Models\Employee::class;
                $document->documentable_id = $document->employee_id;
            }

            // Legacy bridge: the old 'document' field held the upload path.
            if (empty($document->file_path) && !empty($document->document)) {
                $document->file_path = $document->document;
            }

            // The base documents migration requires file_path and file_name.
            // The DataTable file field only populates file_path, so derive the
            // remaining NOT NULL/metadata columns from the stored path.
            if (!empty($document->file_path)) {
                if (empty($document->file_name)) {
                    $document->file_name = pathinfo($document->file_path, PATHINFO_BASENAME);
                }

                if (empty($document->mime_type)) {
                    $disk = (string) config('ui-library.documents.disk', 'documents');

                    $document->mime_type = \Illuminate\Support\Facades\Storage::disk($disk)->mimeType($document->file_path)
                        ?: \Illuminate\Support\Facades\Storage::disk('public')->mimeType($document->file_path)
                        ?: null;
                }
            }

            $document->uploaded_at = $document->uploaded_at ?? now();
        });
    }

    /**
     * Validate the model instance.
     */
    public function validate()
    {
        $validator = Validator::make($this->attributesToArray(), static::$rules, static::$messages);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return true;
    }

    /**
     * Save the model to the database with validation.
     */
    public function save(array $options = [])
    {
        $this->validate();
        return parent::save($options);
    }

    public function employee()
    {
        return $this->belongsTo(\App\Modules\Hr\Models\Employee::class, 'employee_id', 'id');
    }

    public function company()
    {
        return $this->belongsTo(\App\Modules\Hr\Models\Company::class, 'company_id', 'id');
    }

    /**
     * Polymorphic relationship for the documentable entity.
     */
    public function documentable()
    {
        return $this->morphTo();
    }

    /**
     * Get the Font Awesome icon class for this document's file type.
     * Used by DataTable card/list views via iconField => 'file_icon'.
     */
    public function getFileIconAttribute(): string
    {
        $mime = $this->mime_type;

        if ($mime === null) {
            return 'fas fa-file';
        }

        return match (true) {
            str_starts_with($mime, 'image/')       => 'fas fa-file-image',
            $mime === 'application/pdf'            => 'fas fa-file-pdf',
            str_contains($mime, 'word') ||
            str_contains($mime, 'document')        => 'fas fa-file-word',
            str_contains($mime, 'spreadsheet') ||
            str_contains($mime, 'excel')           => 'fas fa-file-excel',
            str_contains($mime, 'presentation') ||
            str_contains($mime, 'powerpoint')      => 'fas fa-file-powerpoint',
            str_contains($mime, 'zip') ||
            str_contains($mime, 'compress')        => 'fas fa-file-archive',
            str_contains($mime, 'text/')           => 'fas fa-file-alt',
            default                                => 'fas fa-file',
        };
    }

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return \App\Modules\Hr\Database\Factories\DocumentFactory::new();
    }
}
