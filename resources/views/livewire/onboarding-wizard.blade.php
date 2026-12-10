<div>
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

            {{-- Step 1: Company Profile --}}
            @if ($step === 1)
                <h5 class="card-title mb-4">Company Profile</h5>
                <p class="text-muted small mb-3">Set up your company's basic information.</p>
                <div class="mb-3">
                    <label class="form-label">Address</label>
                    <input type="text" class="form-control" wire:model="companyAddress" placeholder="e.g., 123 Marina, Lagos Island">
                </div>
                <div class="mb-3">
                    <label class="form-label">Currency</label>
                    <select class="form-select" wire:model="companyCurrency">
                        <option value="NGN">₦ Nigerian Naira (NGN)</option>
                        <option value="USD">$ US Dollar (USD)</option>
                        <option value="GHS">GH₵ Ghanaian Cedi (GHS)</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Timezone</label>
                    <select class="form-select" wire:model="companyTimezone">
                        <option value="Africa/Lagos">Africa/Lagos (UTC+1)</option>
                        <option value="Africa/Accra">Africa/Accra (UTC+0)</option>
                        <option value="UTC">UTC</option>
                    </select>
                </div>
                <div class="d-flex justify-content-end">
                    <button class="btn btn-primary" wire:click="goToStep(2)">Continue</button>
                </div>
            @endif

            {{-- Step 2: Departments & Locations --}}
            @if ($step === 2)
                <h5 class="card-title mb-4">Departments & Locations</h5>

                <h6 class="mb-2">Departments</h6>
                @foreach ($departments as $i => $dept)
                    <div class="input-group mb-2">
                        <input type="text" class="form-control" wire:model="departments.{{ $i }}.name" placeholder="e.g., Engineering, HR, Sales">
                        @if (count($departments) > 1)
                            <button class="btn btn-outline-danger" wire:click="removeDepartment({{ $i }})"><i class="fas fa-times"></i></button>
                        @endif
                    </div>
                @endforeach
                <button class="btn btn-sm btn-outline-primary mb-4" wire:click="addDepartment">+ Add Department</button>

                <h6 class="mb-2">Office Locations</h6>
                @foreach ($locations as $i => $loc)
                    <div class="row g-2 mb-2">
                        <div class="col-5">
                            <input type="text" class="form-control" wire:model="locations.{{ $i }}.name" placeholder="Location name">
                        </div>
                        <div class="col-5">
                            <input type="text" class="form-control" wire:model="locations.{{ $i }}.address" placeholder="Address">
                        </div>
                        @if (count($locations) > 1)
                            <div class="col-2">
                                <button class="btn btn-outline-danger w-100" wire:click="removeLocation({{ $i }})"><i class="fas fa-times"></i></button>
                            </div>
                        @endif
                    </div>
                @endforeach
                <button class="btn btn-sm btn-outline-primary mb-4" wire:click="addLocation">+ Add Location</button>

                <div class="d-flex justify-content-between">
                    <button class="btn btn-outline-secondary" wire:click="goToStep(1)">Back</button>
                    <button class="btn btn-primary" wire:click="goToStep(3)">Continue</button>
                </div>
            @endif

            {{-- Step 3: Invite Employees --}}
            @if ($step === 3)
                <h5 class="card-title mb-4">Invite Your Team</h5>
                <p class="text-muted small mb-3">Add employees who will use WidelyHR. They'll receive an email invitation.</p>
                @foreach ($invites as $i => $invite)
                    <div class="row g-2 mb-2">
                        <div class="col-4">
                            <input type="text" class="form-control" wire:model="invites.{{ $i }}.name" placeholder="Full name">
                        </div>
                        <div class="col-4">
                            <input type="email" class="form-control" wire:model="invites.{{ $i }}.email" placeholder="Email">
                        </div>
                        <div class="col-3">
                            <select class="form-select" wire:model="invites.{{ $i }}.role">
                                <option value="employee">Employee</option>
                                <option value="manager">Manager</option>
                                <option value="hr_officer">HR Officer</option>
                            </select>
                        </div>
                        @if (count($invites) > 1)
                            <div class="col-1">
                                <button class="btn btn-outline-danger w-100" wire:click="removeInvite({{ $i }})"><i class="fas fa-times"></i></button>
                            </div>
                        @endif
                    </div>
                @endforeach
                <button class="btn btn-sm btn-outline-primary mb-4" wire:click="addInvite">+ Add Employee</button>

                <div class="d-flex justify-content-between">
                    <button class="btn btn-outline-secondary" wire:click="goToStep(2)">Back</button>
                    <button class="btn btn-outline-secondary me-2" wire:click="goToStep(4)">Skip for Now</button>
                    <button class="btn btn-primary" wire:click="complete">Complete Setup</button>
                </div>
            @endif

            {{-- Step 4: Done --}}
            @if ($step === 5)
                <div class="text-center py-4">
                    <i class="fas fa-rocket text-primary" style="font-size: 64px;"></i>
                    <h5 class="mt-3">You're All Set!</h5>
                    <p class="text-muted">Your WidelyHR account is ready. Start managing your team.</p>
                    <a href="/login" class="btn btn-primary btn-lg mt-2">
                        <i class="fas fa-arrow-right me-1"></i> Go to Dashboard
                    </a>
                </div>
            @endif

        </div>
    </div>
</div>
