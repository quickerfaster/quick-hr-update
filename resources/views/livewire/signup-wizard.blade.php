<div>
    {{-- Step Indicator --}}
    <div class="step-indicator">
        @for ($i = 1; $i <= 4; $i++)
            <div class="step-dot {{ $step === $i ? 'active' : '' }} {{ $step > $i ? 'done' : '' }}">
                @if ($step > $i) <i class="fas fa-check"></i> @else {{ $i }} @endif
            </div>
            @if ($i < 4)
                <div class="step-line {{ $step > $i ? 'done' : '' }}"></div>
            @endif
        @endfor
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-4">

            {{-- Step 1: Choose Plan --}}
            @if ($step === 1)
                <h5 class="card-title mb-2">Choose Your Plan</h5>
                <p class="text-muted small mb-4">
                    <i class="fas fa-gift text-success me-1"></i>
                    All plans include a <strong>{{ $trialDays }}-day free trial</strong>. No credit card required.
                </p>
                <div class="row g-3">
                    @foreach ($plans as $plan)
                        <div class="col-md-4">
                            <div class="card h-100 {{ $plan->slug === 'professional' ? 'border-primary' : '' }}">
                                <div class="card-body text-center">
                                    @if ($plan->slug === 'professional')
                                        <span class="badge bg-primary mb-2">Most Popular</span>
                                    @endif
                                    <h6>{{ $plan->name }}</h6>
                                    <div class="fs-4 fw-bold text-primary mb-2">
                                        ₦{{ number_format($plan->price_per_employee) }}<small class="text-muted fs-6 fw-normal">/employee/mo</small>
                                    </div>
                                    <small class="text-muted">Min {{ $plan->min_employees }} employees</small>
                                    <p class="small text-muted">{{ $plan->description }}</p>
                                    <button class="btn btn-primary w-100"
                                            wire:click="selectPlan({{ $plan->id }})">
                                        Select {{ $plan->name }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            {{-- Step 2: Company Details --}}
            @if ($step === 2)
                <h5 class="card-title mb-4">Company Details</h5>
                <div class="mb-3">
                    <label class="form-label">Company Name *</label>
                    <input type="text" class="form-control" wire:model="companyName" placeholder="e.g., Acme Nigeria Ltd">
                    @error('companyName') <small class="text-danger">{{ $message }}</small> @enderror
                </div>
                <div class="mb-3">
                    <label class="form-label">Subdomain *</label>
                    <div class="input-group">
                        <input type="text" class="form-control" wire:model.live="subdomain" placeholder="your-company">
                        <span class="input-group-text">.widelyhr.com</span>
                    </div>
                    <small class="text-muted">Your employees will access your portal at <strong>{{ $subdomain ?: 'your-company' }}.widelyhr.com</strong></small>
                    <br><small class="text-muted">Only letters, numbers, and hyphens. Spaces and special characters are automatically converted.</small>
                    @error('subdomain') <small class="text-danger d-block">{{ $message }}</small> @enderror
                </div>
                <div class="mb-3">
                    <label class="form-label">Company Email *</label>
                    <input type="email" class="form-control" wire:model="companyEmail">
                    @error('companyEmail') <small class="text-danger">{{ $message }}</small> @enderror
                </div>
                <div class="mb-3">
                    <label class="form-label">Phone Number</label>
                    <input type="text" class="form-control" wire:model="companyPhone" placeholder="e.g., +234 800 000 0000">
                </div>
                <div class="d-flex justify-content-between">
                    <button class="btn btn-outline-secondary" wire:click="goToStep(1)">Back</button>
                    <button class="btn btn-primary" wire:click="submitStep2">Continue</button>
                </div>
            @endif

            {{-- Step 3: Admin Account --}}
            @if ($step === 3)
                <h5 class="card-title mb-4">Admin Account</h5>
                <p class="text-muted small">This will be the main administrator account for your company.</p>
                <div class="mb-3">
                    <label class="form-label">Full Name *</label>
                    <input type="text" class="form-control" wire:model="adminName">
                    @error('adminName') <small class="text-danger">{{ $message }}</small> @enderror
                </div>
                <div class="mb-3">
                    <label class="form-label">Email Address *</label>
                    <input type="email" class="form-control" wire:model="adminEmail">
                    @error('adminEmail') <small class="text-danger">{{ $message }}</small> @enderror
                </div>
                <div class="mb-3" x-data="{ show: false }">
                    <label class="form-label">Password *</label>
                    <div class="input-group">
                        <input :type="show ? 'text' : 'password'" class="form-control" wire:model="adminPassword" placeholder="Minimum 8 characters">
                        <button type="button" class="btn btn-outline-secondary" @click="show = !show">
                            <i :class="show ? 'fas fa-eye-slash' : 'fas fa-eye'"></i>
                        </button>
                    </div>
                    @error('adminPassword') <small class="text-danger">{{ $message }}</small> @enderror
                </div>
                <div class="mb-3" x-data="{ show: false }">
                    <label class="form-label">Confirm Password *</label>
                    <div class="input-group">
                        <input :type="show ? 'text' : 'password'" class="form-control" wire:model="adminPasswordConfirmation">
                        <button type="button" class="btn btn-outline-secondary" @click="show = !show">
                            <i :class="show ? 'fas fa-eye-slash' : 'fas fa-eye'"></i>
                        </button>
                    </div>
                    @error('adminPasswordConfirmation') <small class="text-danger">{{ $message }}</small> @enderror
                </div>
                <div class="d-flex justify-content-between">
                    <button class="btn btn-outline-secondary" wire:click="goToStep(2)">Back</button>
                    <button class="btn btn-primary" wire:click="submitStep3">Review</button>
                </div>
            @endif

            {{-- Step 4: Review --}}
            @if ($step === 4)
                <h5 class="card-title mb-4">Review Your Information</h5>
                <table class="table table-bordered">
                    <tr><th class="bg-light" colspan="2">Plan</th></tr>
                    <tr><td>Selected Plan</td><td><strong>{{ $selectedPlan?->name }}</strong> — {{ $selectedPlan?->formattedMonthlyPrice() }}/month</td></tr>
                    <tr><th class="bg-light" colspan="2">Company</th></tr>
                    <tr><td>Company Name</td><td>{{ $companyName }}</td></tr>
                    <tr><td>Subdomain</td><td>{{ $subdomain }}.widelyhr.com</td></tr>
                    <tr><td>Email</td><td>{{ $companyEmail }}</td></tr>
                    <tr><td>Phone</td><td>{{ $companyPhone ?: '—' }}</td></tr>
                    <tr><th class="bg-light" colspan="2">Admin Account</th></tr>
                    <tr><td>Name</td><td>{{ $adminName }}</td></tr>
                    <tr><td>Email</td><td>{{ $adminEmail }}</td></tr>
                </table>
                <div class="d-flex justify-content-between">
                    <button class="btn btn-outline-secondary" wire:click="goToStep(3)">Back</button>
                    <button class="btn btn-success" wire:click="submit">
                        <i class="fas fa-check me-1"></i> Submit Signup Request
                    </button>
                </div>
            @endif

            {{-- Step 5: Success --}}
            @if ($step === 5)
                <div class="text-center py-4">
                    <i class="fas fa-check-circle text-success" style="font-size: 64px;"></i>
                    <h5 class="mt-3">Thank You!</h5>
                    <p class="text-muted">{{ session('success') }}</p>
                    <a href="/" class="btn btn-primary mt-2">Back to Home</a>
                </div>
            @endif

        </div>
    </div>
</div>
