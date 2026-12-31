<?php

namespace App\Modules\Hr\Models;

use QuickerFaster\UILibrary\Contracts\Documents\Documentable;
use QuickerFaster\UILibrary\Contracts\Invitations\Invitable;
use QuickerFaster\UILibrary\Traits\HasCompanyScope;
use QuickerFaster\UILibrary\Traits\Documents\HasDocuments;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Modules\Hr\Models\EmployeePosition;
use App\Modules\Hr\Models\EmployeeJobHistory;
use App\Modules\Payroll\Models\EmployeePayrollProfile;
use App\Modules\Hr\Models\EmployeeProfile;
use App\Modules\Hr\Models\Company;
use App\Modules\Attendance\Models\EmployeeWorkPattern;
use App\Models\User;
use App\Modules\Hr\Models\EmployeeGroup;
use App\Modules\Hr\Models\Team;
use App\Modules\Hr\Models\Tag;

use Illuminate\Database\Eloquent\Model;


class Employee extends Model implements Documentable, Invitable
{
    use HasCompanyScope;
    use HasDocuments;
    use HasFactory;

    use SoftDeletes;




    protected $table = 'employees';



    public $timestamps = true;


    protected $fillable = [
        'employee_number', 'first_name', 'last_name', 'email', 'phone', 'company_id', 'employee_group_id', 'hire_date', 'user_id', 'tag_ids', 'kiosk_pin'
    ];

    protected $guarded = [

    ];

    protected $casts = [
        'hire_date' => 'date',
        'tag_ids' => 'array',
    ];

    /**
     * Automatically hash the kiosk_pin when set.
     */
    public function setKioskPinAttribute($value): void
    {
        if ($value && !password_get_info($value)['algo']) {
            $value = bcrypt($value);
        }
        $this->attributes['kiosk_pin'] = $value;
    }

    protected $attributes = [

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

    /*
    |--------------------------------------------------------------------------
    | Documentable Contract
    |--------------------------------------------------------------------------
    */

    public function getDocumentableId(): int|string
    {
        return $this->id;
    }

    public function getDocumentType(): string
    {
        return 'employee_documents';
    }

    public function getDocumentStoragePath(): string
    {
        return app(\App\Support\TenantStoragePathResolver::class)
            ->resolve('employee-documents', $this, 'document');
    }

    public function getDocumentTemplateData(): array
    {
        return [
            'employee_name' => trim($this->first_name . ' ' . $this->last_name),
            'employee_number' => $this->employee_number,
            'email' => $this->email,
        ];
    }

    /**
     * Full name accessor — concatenates first_name and last_name.
     * Used by DataTable relationship resolution (display_field: 'full_name')
     * and anywhere else that references $employee->full_name.
     */
    public function getFullNameAttribute(): string
    {
        return trim($this->first_name . ' ' . $this->last_name);
    }

    /**
     * Profile picture URL accessor — reads from the EmployeeProfile photo field.
     * Returns a full URL suitable for the kiosk API.
     */
    public function getProfilePictureUrlAttribute(): ?string
    {
        $photo = $this->employeeProfile?->photo;

        if (blank($photo)) {
            return null;
        }

        // If it's already a full URL, return as-is
        if (str_starts_with($photo, 'http://') || str_starts_with($photo, 'https://')) {
            return $photo;
        }

        // Convert storage path to URL
        return asset('storage/' . ltrim($photo, '/'));
    }

    public function employeePosition()
    {
        return $this->hasOne(\App\Modules\Hr\Models\EmployeePosition::class, 'employee_id', 'id');
    }

    public function jobHistory()
    {
        return $this->hasMany(\App\Modules\Hr\Models\EmployeeJobHistory::class, 'employee_id', 'id');
    }

    public function employeePayrollProfile()
    {
        return $this->hasOne(\App\Modules\Payroll\Models\EmployeePayrollProfile::class, 'employee_id', 'id');
    }

    public function employeeProfile()
    {
        return $this->hasOne(\App\Modules\Hr\Models\EmployeeProfile::class, 'employee_id', 'id');
    }

    public function company()
    {
        return $this->belongsTo(\App\Modules\Hr\Models\Company::class, 'company_id', 'id');
    }

    public function employeeWorkPatterns()
    {
        return $this->hasMany(\App\Modules\Attendance\Models\EmployeeWorkPattern::class, 'employee_id', 'id');
    }

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id', 'id');
    }

    public function employeeGroup()
    {
        return $this->belongsTo(\App\Modules\Hr\Models\EmployeeGroup::class, 'employee_group_id', 'id');
    }

    public function teams()
    {
        return $this->belongsToMany(\App\Modules\Hr\Models\Team::class, 'employee_team', 'employee_id', 'team_id', 'id', 'id');
    }

    public function tags()
    {
        return $this->morphToMany(\App\Modules\Hr\Models\Tag::class, 'taggable', 'taggables', 'taggable_id', 'tag_id', 'id', 'id');
    }

    /**
     * Get the invitable type key for polymorphic linking.
     */
    public function getInvitableType(): string
    {
        return self::class;
    }

    /**
     * Human-readable onboarding status label.
     */
    public function getOnboardingStatusLabelAttribute(): string
    {
        return match($this->onboarding_status) {
            'complete' => 'Complete',
            'position_pending' => 'Needs Position',
            'company_pending' => 'Needs Company',
            default => 'Not Started',
        };
    }

    /**
     * Bootstrap badge color for onboarding status.
     */
    public function getOnboardingStatusColorAttribute(): string
    {
        return match($this->onboarding_status) {
            'complete' => 'success',
            'position_pending' => 'warning',
            'company_pending' => 'danger',
            default => 'secondary',
        };
    }

    /**
     * Get the unique identifier for this invitable entity.
     */
    public function getInvitableId(): int|string
    {
        return $this->id;
    }

    public function clockEvents(): HasMany
    {
        return $this->hasMany(ClockEvent::class, 'employee_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class, 'employee_id');
    }

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return \App\Modules\Hr\Database\Factories\EmployeeFactory::new();
    }
}
