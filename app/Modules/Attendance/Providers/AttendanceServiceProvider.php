<?php

namespace App\Modules\Attendance\Providers;

use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AttendanceServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Register the ClockInOut Livewire component (moved from library).
        Livewire::component('attendance.clock-in-out', \App\Modules\Attendance\Http\Livewire\ClockInOut::class);

        // Register the Absence Report Form component (ESS wizard step).
        Livewire::component('attendance.absence-report-form', \App\Modules\Attendance\Http\Livewire\AbsenceReportForm::class);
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
            $this->loadViewsFrom($viewsPath, 'attendance');
        }

        // Load with the `web` middleware group so tenant resolution
        // (ResolveTenant), sessions and CSRF apply. loadRoutesFrom() registers
        // the routes with NO middleware, which overwrote the library's `web`
        // registration and left the /api/* routes without ResolveTenant — so
        // the tenant database was never switched and clock-app login failed.
        \Route::middleware('web')->group(__DIR__ . '/../Routes/web.php');
    }
}
