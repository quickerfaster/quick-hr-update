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
                <h5 class="card-title mb-1">Company Profile</h5>
                <p class="text-muted small mb-4">Let's set up your company's basic information.</p>

                <div class="mb-3">
                    <label class="form-label">Company name</label>
                    <input type="text" class="form-control @error('companyName') is-invalid @enderror" wire:model="companyName" placeholder="e.g., Acme Nigeria Ltd">
                    @error('companyName') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="mb-3">
                    <label class="form-label">Address</label>
                    <input type="text" class="form-control @error('companyAddress') is-invalid @enderror" wire:model="companyAddress" placeholder="e.g., 123 Marina, Lagos Island">
                    @error('companyAddress') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Company email</label>
                        <input type="email" class="form-control @error('companyEmail') is-invalid @enderror" wire:model="companyEmail" placeholder="hr@acme.com">
                        @error('companyEmail') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Company phone</label>
                        <input type="text" class="form-control @error('companyPhone') is-invalid @enderror" wire:model="companyPhone" placeholder="+234 800 000 0000">
                        @error('companyPhone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Currency</label>
                        <select class="form-select" wire:model="companyCurrency">
                            <option value="NGN">₦ Nigerian Naira (NGN)</option>
                            <option value="USD">$ US Dollar (USD)</option>
                            <option value="GHS">GH₵ Ghanaian Cedi (GHS)</option>
                            <option value="KES">KSh Kenyan Shilling (KES)</option>
                            <option value="ZAR">R South African Rand (ZAR)</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Timezone</label>
                        <select class="form-select" wire:model="companyTimezone">
                            <option value="Africa/Lagos">Africa/Lagos (UTC+1)</option>
                            <option value="Africa/Accra">Africa/Accra (UTC+0)</option>
                            <option value="Africa/Nairobi">Africa/Nairobi (UTC+3)</option>
                            <option value="Africa/Johannesburg">Africa/Johannesburg (UTC+2)</option>
                            <option value="UTC">UTC</option>
                        </select>
                    </div>
                </div>
                <div class="d-flex justify-content-end">
                    <button class="btn btn-primary" wire:click="saveProfile" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="saveProfile">Continue</span>
                        <span wire:loading wire:target="saveProfile">Saving…</span>
                    </button>
                </div>
            @endif

            {{-- Step 2: Departments & Locations --}}
            @if ($step === 2)
                <h5 class="card-title mb-1">Departments & Locations</h5>
                <p class="text-muted small mb-4">Optional — you can add these later.</p>

                <h6 class="mb-2">Departments</h6>
                @foreach ($departments as $i => $dept)
                    <div class="input-group mb-2">
                        <input type="text" class="form-control" wire:model="departments.{{ $i }}.name" placeholder="e.g., Engineering, HR, Sales">
                        @if (count($departments) > 1)
                            <button class="btn btn-outline-danger" wire:click="removeDepartment({{ $i }})" type="button"><i class="fas fa-times"></i></button>
                        @endif
                    </div>
                @endforeach
                <button class="btn btn-sm btn-outline-primary mb-4" wire:click="addDepartment" type="button">+ Add Department</button>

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
                                <button class="btn btn-outline-danger w-100" wire:click="removeLocation({{ $i }})" type="button"><i class="fas fa-times"></i></button>
                            </div>
                        @endif
                    </div>
                @endforeach
                <button class="btn btn-sm btn-outline-primary mb-4" wire:click="addLocation" type="button">+ Add Location</button>

                <div class="d-flex justify-content-between">
                    <button class="btn btn-outline-secondary" wire:click="$set('step', 1)" type="button">Back</button>
                    <div>
                        <button class="btn btn-outline-secondary me-2" wire:click="skipStructure" type="button">Skip for Now</button>
                        <button class="btn btn-primary" wire:click="saveStructure" wire:loading.attr="disabled" type="button">
                            <span wire:loading.remove wire:target="saveStructure">Continue</span>
                            <span wire:loading wire:target="saveStructure">Saving…</span>
                        </button>
                    </div>
                </div>
            @endif

            {{-- Step 3: Invite Employees --}}
            @if ($step === 3)
                <h5 class="card-title mb-1">Invite Your Team</h5>
                <p class="text-muted small mb-4">Optional — add employees who will use WidelyHR. They'll receive an email invitation.</p>
                @foreach ($invites as $i => $invite)
                    <div class="row g-2 mb-2">
                        <div class="col-4">
                            <input type="text" class="form-control" wire:model="invites.{{ $i }}.name" placeholder="Full name">
                        </div>
                        <div class="col-4">
                            <input type="email" class="form-control @error('invites.'.$i.'.email') is-invalid @enderror" wire:model="invites.{{ $i }}.email" placeholder="Email">
                            @error('invites.'.$i.'.email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-3">
                            <select class="form-select" wire:model="invites.{{ $i }}.role">
                                <option value="employee">Employee</option>
                                <option value="hr_manager">HR Manager</option>
                                <option value="recruiter">Recruiter</option>
                            </select>
                        </div>
                        @if (count($invites) > 1)
                            <div class="col-1">
                                <button class="btn btn-outline-danger w-100" wire:click="removeInvite({{ $i }})" type="button"><i class="fas fa-times"></i></button>
                            </div>
                        @endif
                    </div>
                @endforeach
                <button class="btn btn-sm btn-outline-primary mb-4" wire:click="addInvite" type="button">+ Add Employee</button>

                <div class="d-flex justify-content-between">
                    <button class="btn btn-outline-secondary" wire:click="$set('step', 2)" type="button">Back</button>
                    <div>
                        <button class="btn btn-outline-secondary me-2" wire:click="skipInvites" type="button">Skip for Now</button>
                        <button class="btn btn-primary" wire:click="sendInvites" wire:loading.attr="disabled" type="button">
                            <span wire:loading.remove wire:target="sendInvites">Send Invitations</span>
                            <span wire:loading wire:target="sendInvites">Sending…</span>
                        </button>
                    </div>
                </div>
            @endif

            {{-- Step 4: Done --}}
            @if ($step === 4)
                <div class="text-center py-4">
                    <i class="fas fa-rocket text-primary" style="font-size: 64px;"></i>
                    <h5 class="mt-3">Guided Setup Saved</h5>
                    <p class="text-muted">
                        Your company profile, structure and invitations are saved. Your
                        <strong>Getting Started</strong> checklist on the dashboard tracks any
                        remaining steps — you can finish or skip them any time.
                    </p>
                    <button class="btn btn-primary btn-lg mt-2" wire:click="finish" wire:loading.attr="disabled" type="button">
                        <span wire:loading.remove wire:target="finish"><i class="fas fa-arrow-right me-1"></i> Go to Dashboard</span>
                        <span wire:loading wire:target="finish">Finishing…</span>
                    </button>
                </div>
            @endif

        </div>
    </div>
</div>
