<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Signup Requests — WidelyHR Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h4><i class="fas fa-clipboard-list me-2"></i>Signup Requests</h4>
            <a href="/" class="btn btn-outline-secondary btn-sm">Back to Site</a>
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif

        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        {{-- In-app workflow help — so staff don't have to remember the button
             semantics (Convert vs Send Demo Access). Native <details>, no JS. --}}
        <details class="alert alert-info py-2">
            <summary class="fw-semibold" style="cursor: pointer;">
                <i class="fas fa-circle-question me-1"></i>How this works
            </summary>
            <ul class="mb-0 small mt-2">
                <li><strong>Trial</strong> (from <code>/signup</code>): click <strong>Approve</strong> to provision — the client logs in with the password they chose.</li>
                <li><strong>Demo</strong> (from <code>/demo</code>): click the <strong>envelope</strong> to email the shared demo login, then <strong>Convert</strong> once they buy.</li>
                <li><strong>Convert</strong> and <strong>Send Demo Access</strong> are different stages — a pending demo shows both. The envelope hides after conversion.</li>
            </ul>
        </details>

        @php
            $sourceParam = request('source') ? '&source=' . request('source') : '';
        @endphp

        <ul class="nav nav-tabs mb-3">
            <li class="nav-item">
                <a class="nav-link {{ request('status', 'pending') === 'pending' ? 'active' : '' }}" href="?status=pending{{ $sourceParam }}">
                    Pending <span class="badge bg-warning ms-1">{{ $pendingCount }}</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request('status') === 'approved' ? 'active' : '' }}" href="?status=approved{{ $sourceParam }}">
                    Approved
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request('status') === 'rejected' ? 'active' : '' }}" href="?status=rejected{{ $sourceParam }}">
                    Rejected
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request('status') === 'converted' ? 'active' : '' }}" href="?status=converted{{ $sourceParam }}">
                    Converted
                </a>
            </li>
        </ul>

        @if ($requests->isEmpty())
            <div class="text-center py-5 text-muted">
                <i class="fas fa-inbox fa-3x mb-3"></i>
                <p>No {{ request('status', 'pending') }} signup requests.</p>
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Source</th>
                            <th>Company</th>
                            <th>Plan</th>
                            <th>Subdomain</th>
                            <th>Admin</th>
                            <th>Contact</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($requests as $req)
                            <tr>
                                <td>{{ $req->created_at->format('M d, Y') }}</td>
                                <td>
                                    @if ($req->source === 'demo')
                                        <span class="badge bg-info"><i class="fas fa-video me-1"></i>Demo</span>
                                    @elseif ($req->source === 'manual')
                                        <span class="badge bg-secondary">Manual</span>
                                    @elseif ($req->converted_from_id)
                                        <span class="badge bg-info"><i class="fas fa-arrow-right me-1"></i>Converted</span>
                                    @else
                                        <span class="badge bg-primary"><i class="fas fa-rocket me-1"></i>Trial</span>
                                    @endif
                                </td>
                                <td><strong>{{ $req->company_name }}</strong>
                                    @if ($req->employee_count)
                                        <br><small class="text-muted">{{ $req->employee_count }} employees</small>
                                    @endif
                                </td>
                                <td><span class="badge bg-primary">{{ $req->plan?->name ?? 'N/A' }}</span></td>
                                <td><code>{{ $req->subdomain }}.widelyhr.com</code></td>
                                <td>{{ $req->admin_name }}<br><small class="text-muted">{{ $req->admin_email }}</small></td>
                                <td>{{ $req->company_email }}<br><small class="text-muted">{{ $req->company_phone }}</small></td>
                                <td>
                                    @if ($req->status === 'pending')
                                        <span class="badge bg-warning">Pending</span>
                                    @elseif ($req->status === 'processing')
                                        <span class="badge bg-secondary">
                                            <span class="spinner-border spinner-border-sm me-1" role="status"></span>Processing
                                        </span>
                                    @elseif ($req->status === 'approved')
                                        <span class="badge bg-success">Approved</span>
                                    @elseif ($req->status === 'converted')
                                        <span class="badge bg-info"><i class="fas fa-arrow-right me-1"></i>Converted</span>
                                    @else
                                        <span class="badge bg-danger">Rejected</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($req->status === 'pending' && $req->source === 'demo')
                                        {{-- Demo requests have no plan/subdomain — Convert, not Approve --}}
                                        <form method="POST" action="/system/signup-requests/{{ $req->id }}/convert" class="d-inline">
                                            @csrf
                                            <select name="plan_id" class="form-select form-select-sm d-inline-block w-auto me-1" title="Plan">
                                                @foreach ($plans as $plan)
                                                    <option value="{{ $plan->id }}"
                                                        {{ $plan->slug === 'professional' ? 'selected' : '' }}>
                                                        {{ $plan->name }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            <button class="btn btn-sm btn-info"
                                                title="Convert to a customer account (post-sale) — the client gets a 'set your password' email">
                                                <i class="fas fa-rocket me-1"></i>Convert
                                            </button>
                                        </form>
                                        <form method="POST" action="/system/signup-requests/{{ $req->id }}/reject" class="d-inline">
                                            @csrf
                                            <button class="btn btn-sm btn-danger" title="Reject this demo request">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </form>
                                    @elseif ($req->status === 'pending')
                                        <form method="POST" action="/system/signup-requests/{{ $req->id }}/approve" class="d-inline">
                                            @csrf
                                            <button class="btn btn-sm btn-success"
                                                title="Approve & provision — the client logs in with the password they chose">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </form>
                                        <form method="POST" action="/system/signup-requests/{{ $req->id }}/reject" class="d-inline">
                                            @csrf
                                            <button class="btn btn-sm btn-danger" title="Reject this request">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </form>
                                    @endif

                                    {{-- Deliver the shared demo credentials (Sales-triggered, not on the
                                         public form). Hidden once converted — the client then has
                                         their own account and no longer needs the shared sandbox. --}}
                                    @if ($req->source === 'demo' && $req->status !== 'converted')
                                        <form method="POST" action="/system/signup-requests/{{ $req->id }}/send-demo-access" class="d-inline">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-info"
                                                title="Email the shared demo login (pre-sale) — do this before the demo call">
                                                <i class="fas fa-envelope"></i>
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Prevent double-submits: disable buttons once a form is submitted.
         (Server-side, approve/convert atomically claim the request too.) --}}
    <script>
        document.querySelectorAll('form').forEach(function (form) {
            form.addEventListener('submit', function () {
                form.querySelectorAll('button').forEach(function (btn) {
                    btn.disabled = true;
                });
            });
        });
    </script>
</body>
</html>
