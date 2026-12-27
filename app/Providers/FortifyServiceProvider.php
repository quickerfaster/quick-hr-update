<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip()
            );
        });

        $this->app->singleton(LoginResponse::class, function () {
            return new class implements LoginResponse {
                public function toResponse($request)
                {
                    $user = $request->user();

                    return match (true) {
                        // ESS employees → My Portal
                        $user->hasRole('employee') && !$user->hasAnyRole(['super_admin', 'company_admin'])
                            => redirect()->intended('/hr/my-portal'),

                        // Admins → first-login onboarding, else Admin dashboard
                        $user->hasAnyRole(['super_admin', 'company_admin'])
                            => $this->adminLanding($user),

                        // Payroll officers → Payroll dashboard (full config + processing view)
                        // Phase 1-3: payroll module is disabled; falls through to default
                        $user->hasRole('payroll_officer') && config('ui-library.modules.payroll.enabled', false)
                            => redirect()->intended('/payroll/dashboard'),

                        // HR managers → HR dashboard (cross-module workforce summary)
                        $user->hasRole('hr_manager')
                            => redirect()->intended('/hr/dashboard'),

                        // Everyone else → My Portal (universal landing page with full navigation)
                        default
                            => redirect()->intended('/hr/my-portal'),
                    };
                }

                /**
                 * A tenant admin always lands on the admin dashboard. For a
                 * company that has not finished first-run setup, the persistent
                 * "Getting Started" checklist is shown there (resumable until
                 * every task is completed or skipped). The guided wizard stays
                 * available from the checklist via onboarding.client.
                 */
                protected function adminLanding($user)
                {
                    // The shared demo sandbox is never onboarded.
                    $demo = config('tenancy.demo_subdomain');
                    $isDemo = $demo && explode('.', request()->getHost())[0] === $demo;

                    if (! $isDemo && $user->hasRole('company_admin') && ! empty($user->company_id)) {
                        $company = \App\Modules\Hr\Models\Company::on('central')->find($user->company_id);

                        if ($company && $company->needsOnboarding()) {
                            $checklist = \App\Services\Onboarding\CompanyOnboardingChecklist::forCompany($company);

                            // Every checklist task already completed or skipped?
                            // Resolve the legacy onboarding flag.
                            if ($checklist && $checklist->isResolved()) {
                                $company->markOnboardingComplete();
                            }
                        }
                    }

                    return redirect()->intended('/admin/dashboard');
                }
            };
        });
    }
}
