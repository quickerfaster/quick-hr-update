{{--
    Client accounts list with "Login as" (impersonation) actions.

    Central domain only. Rendered by ImpersonationController@accounts, and also
    via the library's System catch-all (which resolves qf-core::system.accounts
    → resources/views/vendor/qf-core/system/accounts.blade.php → this view).
    The catch-all only passes $id, so fetch the accounts here when $users is
    not provided.
--}}
@php
    $users = $users ?? \App\Models\User::query()
        ->orderBy('name')
        ->limit(500)
        ->get()
        ->reject(fn ($u) => $u->hasAnyRole(\App\Support\PlatformRoles::ROLES))
        ->values();
@endphp

<x-qf::navigation-layout context="accounts" moduleName="system" :overrides="[]">
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">Client Accounts</h5>
            <span class="badge bg-secondary">{{ $users->count() }}</span>
        </div>
        <div class="card-body">
            <p class="text-muted small">
                Use <strong>Login as</strong> to start a support impersonation session. You will be
                redirected to the client's tenant subdomain and an audit record is created. Platform
                staff accounts are never listed here.
            </p>

            @if ($users->isEmpty())
                <div class="text-center text-muted py-4">No client accounts found.</div>
            @else
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Company</th>
                                <th>Roles</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($users as $user)
                                <tr>
                                    <td>{{ $user->name }}</td>
                                    <td>{{ $user->email }}</td>
                                    <td>
                                        @php
                                            $company = $user->company_id
                                                ? \App\Modules\Hr\Models\Company::on('central')->find($user->company_id)
                                                : null;
                                        @endphp
                                        {{ $company?->name ?? '—' }}
                                        @if ($company?->subdomain)
                                            <span class="text-muted small">({{ $company->subdomain }})</span>
                                        @endif
                                    </td>
                                    <td>
                                        @foreach ($user->getRoleNames() as $role)
                                            <span class="badge bg-light text-dark border">{{ $role }}</span>
                                        @endforeach
                                    </td>
                                    <td class="text-end">
                                        <form method="POST" action="/system/impersonate/{{ $user->id }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-primary">
                                                <i class="fas fa-user-shield me-1"></i> Login as
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-qf::navigation-layout>
