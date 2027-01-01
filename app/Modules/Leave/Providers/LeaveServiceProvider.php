<?php

namespace App\Modules\Leave\Providers;

use Illuminate\Support\ServiceProvider;
use App\Modules\Leave\Listeners\SyncLeaveRequestStatus;
use QuickerFaster\UILibrary\Events\Workflows\WorkflowApproved;
use QuickerFaster\UILibrary\Events\Workflows\WorkflowCancelled;
use QuickerFaster\UILibrary\Events\Workflows\WorkflowRejected;
use QuickerFaster\UILibrary\Events\Workflows\WorkflowRecalled;
use Illuminate\Support\Facades\Event;

class LeaveServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            \QuickerFaster\UILibrary\Contracts\FieldTypes\CalendarEnhancementProvider::class,
            \App\Modules\Leave\Services\LeaveCalendarEnhancementProvider::class
        );

        // Register workflow entity type so the Workflow Definition Wizard
        // offers "Leave Request" as a known entity with key "leave_request".
        $this->mergeConfigFrom(base_path('config/workflow-entities.php'), 'ui-library.workflows.entity_types');
    }

    /**
     * Bootstrap any application services.
     *
     * The library's ModuleServiceProvider also auto-discovers modules under
     * app/Modules/* and loads their views/routes/migrations by convention.
     * These explicit registrations make the module self-contained so it can
     * boot independently of that convention.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');

        $viewsPath = __DIR__ . '/../Resources/views';
        if (is_dir($viewsPath)) {
            $this->loadViewsFrom($viewsPath, 'leave');
        }

        \Route::middleware('web')->group(__DIR__ . '/../Routes/web.php');

        // Register console commands
        $this->commands([
            \App\Modules\Leave\Console\Commands\AccrueLeaveCommand::class,
        ]);

        // Register Leave-specific Livewire components
        \Livewire\Livewire::component('leave-wizard-form', \App\Modules\Leave\Http\Livewire\LeaveWizardForm::class);
        \Livewire\Livewire::component('qf.admin-leave-hub', \App\Modules\Leave\Http\Livewire\AdminLeaveHub::class);
        \Livewire\Livewire::component('qf.leave-request-detail', \App\Modules\Leave\Http\Livewire\LeaveRequestDetail::class);
        \Livewire\Livewire::component('leave-document-upload', \App\Modules\Leave\Http\Livewire\LeaveDocumentUpload::class);

        Event::listen(
            WorkflowApproved::class,
            [SyncLeaveRequestStatus::class, 'handleWorkflowApproved']
        );
        Event::listen(
            WorkflowRejected::class,
            [SyncLeaveRequestStatus::class, 'handleWorkflowRejected']
        );
        Event::listen(
            WorkflowRecalled::class,
            [SyncLeaveRequestStatus::class, 'handleWorkflowRecalled']
        );
        Event::listen(
            WorkflowCancelled::class,
            [SyncLeaveRequestStatus::class, 'handleWorkflowCancelled']
        );
    }
}
