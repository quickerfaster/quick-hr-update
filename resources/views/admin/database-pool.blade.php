<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Pool — WidelyHR Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h4><i class="fas fa-database me-2"></i>Database Pool</h4>
            <a href="/system/signup-requests" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-clipboard-list me-1"></i>Signup Requests
            </a>
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif

        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        {{-- Low pool warning --}}
        @if ($lowPool)
            <div class="alert alert-warning d-flex align-items-center">
                <i class="fas fa-triangle-exclamation fa-2x me-3"></i>
                <div>
                    <strong>Low database pool!</strong>
                    Only <strong>{{ $available }}</strong> database(s) available.
                    New signups will fail when the pool is empty. Add databases below.
                </div>
            </div>
        @endif

        {{-- Stats --}}
        <div class="row mb-4">
            <div class="col-md-3 col-6 mb-2">
                <div class="card text-center">
                    <div class="card-body">
                        <h2 class="mb-0">{{ $total }}</h2>
                        <small class="text-muted">Total</small>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-6 mb-2">
                <div class="card text-center border-success">
                    <div class="card-body">
                        <h2 class="mb-0 text-success">{{ $available }}</h2>
                        <small class="text-muted">Available</small>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-6 mb-2">
                <div class="card text-center border-primary">
                    <div class="card-body">
                        <h2 class="mb-0 text-primary">{{ $assigned }}</h2>
                        <small class="text-muted">Assigned</small>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-6 mb-2">
                <div class="card text-center {{ $failed > 0 ? 'border-danger' : '' }}">
                    <div class="card-body">
                        <h2 class="mb-0 {{ $failed > 0 ? 'text-danger' : '' }}">{{ $failed }}</h2>
                        <small class="text-muted">Failed</small>
                    </div>
                </div>
            </div>
        </div>

        {{-- Pool table --}}
        <div class="card mb-4">
            <div class="card-header bg-light">
                <strong><i class="fas fa-list me-2"></i>All Databases</strong>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Database</th>
                            <th>Status</th>
                            <th>Company</th>
                            <th>Assigned At</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($databases as $db)
                            <tr>
                                <td><code>{{ $db->database_name }}</code></td>
                                <td>
                                    @if ($db->status === 'available')
                                        <span class="badge bg-success">Available</span>
                                    @elseif ($db->status === 'assigned')
                                        <span class="badge bg-primary">Assigned</span>
                                    @else
                                        <span class="badge bg-danger">{{ ucfirst($db->status) }}</span>
                                    @endif
                                </td>
                                <td>{{ $db->company?->name ?? '—' }}</td>
                                <td>{{ $db->assigned_at?->format('M d, Y') ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">
                                    <i class="fas fa-database fa-2x mb-2 d-block"></i>
                                    No databases in the pool yet.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="row">
            {{-- Add to Pool form --}}
            <div class="col-lg-6 mb-4">
                <div class="card h-100">
                    <div class="card-header bg-light">
                        <strong><i class="fas fa-plus-circle me-2"></i>Add to Pool</strong>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-info small">
                            <i class="fas fa-info-circle me-1"></i>
                            <strong>cPanel note:</strong> this form does NOT create physical databases.
                            Create them first in cPanel / phpMyAdmin, then register their full names here
                            (one per line) — include the cPanel account prefix and hyphens if present
                            (e.g. <code>widelyh_db-001</code>).
                        </div>
                        <form method="POST" action="/system/database-pool/add">
                            @csrf
                            <div class="mb-3">
                                <label class="form-label">Database names (one per line)</label>
                                <textarea name="database_names" rows="5" class="form-control font-monospace"
                                    placeholder="{{ $suggestedNames[0] ?? 'client_011' }}&#10;{{ $suggestedNames[1] ?? 'client_012' }}&#10;{{ $suggestedNames[2] ?? 'client_013' }}"
                                    required></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-plus me-1"></i>Add to Pool
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            {{-- SQL generation helper --}}
            <div class="col-lg-6 mb-4">
                <div class="card h-100">
                    <div class="card-header bg-light">
                        <strong><i class="fas fa-terminal me-2"></i>Create Databases in phpMyAdmin</strong>
                    </div>
                    <div class="card-body">
                        <p class="text-muted small">
                            Run this SQL in phpMyAdmin to create the next suggested databases,
                            then register them with the "Add to Pool" form.
                        </p>
                        <pre class="bg-dark text-light p-3 rounded" id="create-sql">@foreach ($suggestedNames as $name)CREATE DATABASE IF NOT EXISTS `{{ $name }}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
@endforeach</pre>
                        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="copySql()">
                            <i class="fas fa-copy me-1"></i>Copy SQL
                        </button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Shared demo environment --}}
        <div class="row">
            <div class="col-12 mb-4">
                <div class="card">
                    <div class="card-header bg-light">
                        <strong><i class="fas fa-flask me-2"></i>Shared Demo Environment</strong>
                    </div>
                    <div class="card-body">
                        <p class="text-muted small mb-2">
                            Resets the shared demo database
                            (<code>{{ config('tenancy.demo_database', 'client_demo') }}</code>) — drops all data,
                            re-runs migrations, and re-seeds the demo company, employees, attendance, leave and
                            payroll. It also runs weekly on its own; use this to freshen it before a prospect call.
                            <strong>The queue worker must be running.</strong>
                        </p>
                        <form method="POST" action="/system/demo/reset"
                              onsubmit="this.querySelector('button').disabled=true;">
                            @csrf
                            <button type="submit" class="btn btn-warning">
                                <i class="fas fa-rotate me-1"></i>Reset Demo Database
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function copySql() {
            const el = document.getElementById('create-sql');
            navigator.clipboard.writeText(el.innerText).then(() => {
                alert('SQL copied to clipboard.');
            });
        }
    </script>
</body>
</html>
