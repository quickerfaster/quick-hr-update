<div class="demo-request-form">
    @if ($submitted)
        <div class="text-center py-5">
            <div class="mb-3">
                <i class="fas fa-check-circle fa-4x text-success"></i>
            </div>
            <h4>Thank You, {{ $contactName }}!</h4>
            <p class="text-muted mb-4">
                We've received your demo request for <strong>{{ $companyName }}</strong>.
                Our team will reach out to <strong>{{ $email }}</strong> within 24 hours
                to schedule a personalized walkthrough.
            </p>
            <p class="text-muted small">
                Want to explore on your own in the meantime?
            </p>
            <a href="/signup" class="btn btn-outline-primary">
                <i class="fas fa-rocket me-2"></i>Start a Free Trial
            </a>
        </div>
    @else
        <form wire:submit="submit" class="row g-3">
            <div class="col-md-6">
                <label for="companyName" class="form-label">Company Name *</label>
                <input type="text" id="companyName" wire:model="companyName"
                       class="form-control @error('companyName') is-invalid @enderror"
                       placeholder="e.g., Acme Nigeria Ltd">
                @error('companyName') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6">
                <label for="contactName" class="form-label">Your Name *</label>
                <input type="text" id="contactName" wire:model="contactName"
                       class="form-control @error('contactName') is-invalid @enderror"
                       placeholder="e.g., Jane Doe">
                @error('contactName') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6">
                <label for="email" class="form-label">Work Email *</label>
                <input type="email" id="email" wire:model="email"
                       class="form-control @error('email') is-invalid @enderror"
                       placeholder="jane@acme.com">
                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6">
                <label for="phone" class="form-label">Phone Number</label>
                <input type="tel" id="phone" wire:model="phone"
                       class="form-control @error('phone') is-invalid @enderror"
                       placeholder="+234 800 000 0000">
                @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6">
                <label for="employeeCount" class="form-label">Number of Employees</label>
                <select id="employeeCount" wire:model="employeeCount"
                        class="form-select @error('employeeCount') is-invalid @enderror">
                    <option value="">Select range...</option>
                    <option value="1-10">1-10</option>
                    <option value="11-50">11-50</option>
                    <option value="51-200">51-200</option>
                    <option value="201-500">201-500</option>
                    <option value="501+">501+</option>
                </select>
                @error('employeeCount') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-12">
                <label for="notes" class="form-label">What are you looking for?</label>
                <textarea id="notes" wire:model="notes" rows="3"
                          class="form-control @error('notes') is-invalid @enderror"
                          placeholder="Tell us about your HR & payroll needs, current challenges, or any specific features you'd like to see..."></textarea>
                @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                <div class="form-text">Optional — helps us prepare a tailored demo for you.</div>
            </div>

            <div class="col-12">
                <button type="submit" class="btn btn-accent btn-lg px-5">
                    <span wire:loading.remove wire:target="submit">
                        <i class="fas fa-paper-plane me-2"></i>Request Demo
                    </span>
                    <span wire:loading wire:target="submit">
                        <span class="spinner-border spinner-border-sm me-2"></span>Submitting...
                    </span>
                </button>
            </div>
        </form>
    @endif
</div>
