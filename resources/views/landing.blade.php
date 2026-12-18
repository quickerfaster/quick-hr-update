<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WidelyHR — Smart HR & Payroll for Nigerian Businesses</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #1565C0;
            --primary-dark: #0D47A1;
            --accent: #FF6F00;
        }
        body { font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; }
        .hero {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 80px 0 60px;
        }
        .hero h1 { font-size: 2.8rem; font-weight: 800; }
        .hero .lead { font-size: 1.25rem; opacity: 0.9; }
        .section { padding: 80px 0; }
        .section-title { font-weight: 700; margin-bottom: 16px; }
        .feature-icon {
            width: 64px; height: 64px;
            background: rgba(21,101,192,0.1);
            border-radius: 16px;
            display: flex; align-items: center; justify-content: center;
            font-size: 28px; color: var(--primary);
            margin-bottom: 16px;
        }
        .pricing-card {
            border: 2px solid #e0e0e0;
            border-radius: 16px;
            padding: 32px 24px;
            text-align: center;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .pricing-card:hover { transform: translateY(-4px); box-shadow: 0 8px 24px rgba(0,0,0,0.1); }
        .pricing-card.featured {
            border-color: var(--primary);
            background: linear-gradient(180deg, rgba(21,101,192,0.05) 0%, white 100%);
        }
        .pricing-card .price {
            font-size: 2.5rem; font-weight: 800; color: var(--primary);
        }
        .pricing-card .period { color: #666; font-size: 0.9rem; }
        .pricing-card ul { list-style: none; padding: 0; text-align: left; }
        .pricing-card ul li { padding: 8px 0; }
        .pricing-card ul li i.fa-check { color: #2E7D32; margin-right: 8px; }
        .navbar { background: white; box-shadow: 0 1px 4px rgba(0,0,0,0.08); }
        .navbar-brand { font-weight: 700; color: var(--primary) !important; }
        .btn-primary { background: var(--primary); border-color: var(--primary); }
        .btn-primary:hover { background: var(--primary-dark); }
        .btn-outline-primary { color: var(--primary); border-color: var(--primary); }
        .btn-outline-primary:hover { background: var(--primary); color: white; }
        .btn-accent { background: var(--accent); border-color: var(--accent); color: white; }
        .btn-accent:hover { background: #E65100; color: white; }
        footer { background: #1a1a2e; color: #aaa; padding: 40px 0; }
        footer a { color: #ccc; text-decoration: none; }
        footer a:hover { color: white; }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar navbar-expand-lg sticky-top">
    <div class="container">
        <a class="navbar-brand" href="/">
            <i class="fas fa-users-cog me-2"></i>WidelyHR
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto">
                <li class="nav-item"><a class="nav-link" href="#features">Features</a></li>
                <li class="nav-item"><a class="nav-link" href="#pricing">Pricing</a></li>
                <li class="nav-item"><a class="nav-link" href="/demo">Demo</a></li>
                <li class="nav-item"><a class="nav-link" href="#contact">Contact</a></li>
                <li class="nav-item ms-2">
                    <a href="/login" class="btn btn-outline-primary btn-sm">Login</a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<!-- Hero -->
<section class="hero">
    <div class="container text-center">
        <h1>HR & Payroll Made Simple</h1>
        <p class="lead mb-4">Attendance tracking, leave management, payroll processing, and employee self-service — all in one platform built for Nigerian businesses.</p>
        <div class="mt-4">
            <a href="/demo" class="btn btn-accent btn-lg me-3">Book a Demo</a>
            <a href="/signup" class="btn btn-outline-light btn-lg">Start Free Trial</a>
        </div>
    </div>
</section>

<!-- Features -->
<section id="features" class="section">
    <div class="container">
        <h2 class="section-title text-center mb-5">Everything You Need to Manage Your Team</h2>
        <div class="row g-4">
            <div class="col-md-4">
                <div class="feature-icon"><i class="fas fa-user-clock"></i></div>
                <h5>Time & Attendance</h5>
                <p class="text-muted">Clock in/out via web, mobile app, kiosk, or biometric devices. GPS geofencing, shift management, and overtime tracking.</p>
            </div>
            <div class="col-md-4">
                <div class="feature-icon"><i class="fas fa-calendar-check"></i></div>
                <h5>Leave Management</h5>
                <p class="text-muted">Streamlined leave requests, approvals, balance tracking, and holiday calendars. Employees apply, managers approve.</p>
            </div>
            <div class="col-md-4">
                <div class="feature-icon"><i class="fas fa-money-bill-wave"></i></div>
                <h5>Payroll Processing</h5>
                <p class="text-muted">Automated payroll runs with tax, pension, and deduction handling. Payslip generation and direct bank file export.</p>
            </div>
            <div class="col-md-4">
                <div class="feature-icon"><i class="fas fa-mobile-alt"></i></div>
                <h5>Employee Self-Service</h5>
                <p class="text-muted">Employees access payslips, request leave, view attendance, and update profiles from any device.</p>
            </div>
            <div class="col-md-4">
                <div class="feature-icon"><i class="fas fa-fingerprint"></i></div>
                <h5>Biometric Integration</h5>
                <p class="text-muted">Connect ZKTeco, Hikvision, and DES biometric devices. Face recognition, fingerprint, and PIN-based clocking.</p>
            </div>
            <div class="col-md-4">
                <div class="feature-icon"><i class="fas fa-building"></i></div>
                <h5>Multi-Company & Multi-Location</h5>
                <p class="text-muted">Manage multiple companies and branches from one account. Each with its own policies, shifts, and locations.</p>
            </div>
        </div>
    </div>
</section>

<!-- Pricing -->
<section id="pricing" class="section bg-light">
    <div class="container">
        <h2 class="section-title text-center mb-2">Simple, Transparent Pricing</h2>
        <p class="text-center text-muted mb-5">Per-employee pricing that scales with your team. Minimum 10 employees.</p>
        <div class="row g-4 justify-content-center">
            <!-- Starter -->
            <div class="col-md-4">
                <div class="pricing-card h-100">
                    <h5 class="text-uppercase text-muted">Starter</h5>
                    <div class="price">₦500<span class="fs-6">/employee</span></div>
                    <div class="period">per month · min 10 employees</div>
                    <hr>
                    <ul>
                        <li><i class="fas fa-check"></i> Time & Attendance</li>
                        <li><i class="fas fa-check"></i> Leave Management</li>
                        <li><i class="fas fa-check"></i> Employee Self-Service</li>
                        <li><i class="fas fa-check"></i> Web Clock-In/Out</li>
                        <li><i class="fas fa-check"></i> 1 Company</li>
                        <li><i class="fas fa-check"></i> Email Support</li>
                    </ul>
                    <a href="/signup" class="btn btn-outline-primary w-100 mt-3">Get Started</a>
                </div>
            </div>
            <!-- Professional -->
            <div class="col-md-4">
                <div class="pricing-card featured h-100">
                    <span class="badge bg-primary mb-2">Most Popular</span>
                    <h5 class="text-uppercase text-muted">Professional</h5>
                    <div class="price">₦1,000<span class="fs-6">/employee</span></div>
                    <div class="period">per month · min 10 employees</div>
                    <hr>
                    <ul>
                        <li><i class="fas fa-check"></i> Everything in Starter</li>
                        <li><i class="fas fa-check"></i> Payroll Processing</li>
                        <li><i class="fas fa-check"></i> Biometric Device Integration</li>
                        <li><i class="fas fa-check"></i> Kiosk & Clock Apps</li>
                        <li><i class="fas fa-check"></i> Up to 5 Companies</li>
                        <li><i class="fas fa-check"></i> Priority Support</li>
                    </ul>
                    <a href="/signup" class="btn btn-primary w-100 mt-3">Get Started</a>
                </div>
            </div>
            <!-- Enterprise -->
            <div class="col-md-4">
                <div class="pricing-card h-100">
                    <h5 class="text-uppercase text-muted">Enterprise</h5>
                    <div class="price">Custom</div>
                    <div class="period">tailored to your needs</div>
                    <hr>
                    <ul>
                        <li><i class="fas fa-check"></i> Everything in Professional</li>
                        <li><i class="fas fa-check"></i> Unlimited Companies</li>
                        <li><i class="fas fa-check"></i> Custom Integrations</li>
                        <li><i class="fas fa-check"></i> Dedicated Account Manager</li>
                        <li><i class="fas fa-check"></i> On-Premise Option</li>
                        <li><i class="fas fa-check"></i> SLA Guarantee</li>
                    </ul>
                    <a href="#contact" class="btn btn-outline-primary w-100 mt-3">Contact Us</a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Contact -->
<section id="contact" class="section">
    <div class="container text-center">
        <h2 class="section-title">Ready to Get Started?</h2>
        <p class="text-muted mb-4">Contact our sales team for a demo or to set up your account.</p>
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="d-flex justify-content-center gap-3">
                    <a href="mailto:sales@widelyhr.com" class="btn btn-primary btn-lg">
                        <i class="fas fa-envelope me-2"></i> sales@widelyhr.com
                    </a>
                    <a href="tel:+2348000000000" class="btn btn-outline-primary btn-lg">
                        <i class="fas fa-phone me-2"></i> Call Us
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Footer -->
<footer>
    <div class="container">
        <div class="row">
            <div class="col-md-6">
                <h5 class="text-white">WidelyHR</h5>
                <p class="small">Smart HR & Payroll for Nigerian Businesses.</p>
            </div>
            <div class="col-md-3">
                <h6 class="text-white">Product</h6>
                <a href="#features" class="d-block small">Features</a>
                <a href="#pricing" class="d-block small">Pricing</a>
            </div>
            <div class="col-md-3">
                <h6 class="text-white">Company</h6>
                <a href="#contact" class="d-block small">Contact</a>
                <a href="/login" class="d-block small">Login</a>
            </div>
        </div>
        <hr class="border-secondary">
        <p class="small text-center mb-0">&copy; {{ date('Y') }} WidelyHR. All rights reserved.</p>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
