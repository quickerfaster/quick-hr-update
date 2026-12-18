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
        body { font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; overflow-x: hidden; }

        /* ── Hero ── */
        .hero {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 100px 0 80px;
            position: relative;
            overflow: hidden;
        }
        .hero::after {
            content: '';
            position: absolute;
            bottom: -50px;
            right: -50px;
            width: 300px; height: 300px;
            background: rgba(255,255,255,0.03);
            border-radius: 50%;
        }
        .hero h1 { font-size: clamp(2rem, 5vw, 3.2rem); font-weight: 800; line-height: 1.2; }
        .hero .lead { font-size: clamp(1rem, 2.5vw, 1.3rem); opacity: 0.9; max-width: 700px; margin: 0 auto; }

        /* ── Sections ── */
        .section { padding: 80px 0; }
        .section-sm { padding: 60px 0; }
        .section-title { font-weight: 700; margin-bottom: 8px; }
        .section-subtitle { color: #6c757d; font-size: 1.1rem; margin-bottom: 40px; }

        /* ── Feature Icons ── */
        .feature-icon {
            width: 64px; height: 64px;
            background: rgba(21,101,192,0.1);
            border-radius: 16px;
            display: flex; align-items: center; justify-content: center;
            font-size: 28px; color: var(--primary);
            margin-bottom: 16px;
        }

        /* ── Pricing Cards ── */
        .pricing-card {
            border: 2px solid #e0e0e0;
            border-radius: 16px; padding: 32px 24px; text-align: center;
            transition: transform 0.2s, box-shadow 0.2s;
            background: white;
        }
        .pricing-card:hover { transform: translateY(-4px); box-shadow: 0 8px 24px rgba(0,0,0,0.1); }
        .pricing-card.featured {
            border-color: var(--primary);
            background: linear-gradient(180deg, rgba(21,101,192,0.05) 0%, white 100%);
        }
        .pricing-card .price { font-size: 2.2rem; font-weight: 800; color: var(--primary); }
        .pricing-card .period { color: #666; font-size: 0.85rem; }
        .pricing-card ul { list-style: none; padding: 0; text-align: left; margin: 0; }
        .pricing-card ul li { padding: 7px 0; font-size: 0.95rem; }
        .pricing-card ul li i.fa-check { color: #2E7D32; margin-right: 8px; }
        .pricing-card ul li i.fa-minus { color: #ccc; margin-right: 8px; }

        /* ── Comparison Table ── */
        .comparison-table { font-size: 0.95rem; }
        .comparison-table th { background: var(--primary); color: white; font-weight: 600; border: none; }
        .comparison-table th:first-child { border-radius: 8px 0 0 0; }
        .comparison-table th:last-child { border-radius: 0 8px 0 0; background: #FF6F00; }
        .comparison-table td { vertical-align: middle; padding: 12px 16px; }
        .comparison-table tr:nth-child(even) td { background: #f8f9fa; }
        .comparison-table .fa-check { color: #2E7D32; }
        .comparison-table .fa-minus { color: #ccc; }
        .comparison-table .fa-star { color: var(--accent); }

        /* ── Social Proof ── */
        .social-proof { background: linear-gradient(180deg, #f0f4ff 0%, white 100%); }
        .stat-number { font-size: clamp(1.8rem, 4vw, 2.8rem); font-weight: 800; color: var(--primary); line-height: 1; }
        .stat-label { color: #666; font-size: 0.9rem; margin-top: 4px; }
        .testimonial-card {
            background: white;
            border-radius: 16px;
            padding: 32px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.06);
            border-left: 4px solid var(--primary);
        }
        .testimonial-card .quote { font-style: italic; color: #444; line-height: 1.7; }
        .testimonial-card .author { font-weight: 600; color: #222; }
        .testimonial-card .role { color: #888; font-size: 0.85rem; }
        .logo-strip img { height: 40px; opacity: 0.5; filter: grayscale(100%); margin: 0 20px; }
        .logo-strip img:hover { opacity: 0.8; }

        /* ── CTA ── */
        .cta-section {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
        }

        /* ── Buttons ── */
        .btn-primary { background: var(--primary); border-color: var(--primary); font-weight: 600; }
        .btn-primary:hover { background: var(--primary-dark); }
        .btn-outline-primary { color: var(--primary); border-color: var(--primary); font-weight: 600; }
        .btn-outline-primary:hover { background: var(--primary); color: white; }
        .btn-accent { background: var(--accent); border-color: var(--accent); color: white; font-weight: 600; }
        .btn-accent:hover { background: #E65100; color: white; }
        .btn-outline-light:hover { color: var(--primary); }

        /* ── Navbar ── */
        .navbar { background: white; box-shadow: 0 1px 4px rgba(0,0,0,0.08); }
        .navbar-brand { font-weight: 700; color: var(--primary) !important; font-size: 1.3rem; }

        /* ── Footer ── */
        footer { background: #1a1a2e; color: #aaa; padding: 40px 0; }
        footer a { color: #ccc; text-decoration: none; }
        footer a:hover { color: white; }

        /* ── Mobile ── */
        @media (max-width: 767.98px) {
            .hero { padding: 60px 0 50px; text-align: center; }
            .hero .btn { display: block; width: 100%; margin: 8px 0 !important; }
            .section { padding: 50px 0; }
            .pricing-card { margin-bottom: 20px; }
            .comparison-table { font-size: 0.8rem; }
            .comparison-table td, .comparison-table th { padding: 8px 10px; }
            .testimonial-card { margin-bottom: 20px; }
            .stat-number { font-size: 1.6rem; }
            .navbar .btn { margin-top: 8px; width: 100%; }
        }
    </style>
</head>
<body>

<!-- ═══════════════════════════════════════════════════════════════
     NAVBAR
     ═══════════════════════════════════════════════════════════════ -->
<nav class="navbar navbar-expand-lg sticky-top">
    <div class="container">
        <a class="navbar-brand" href="/">
            <i class="fas fa-users-cog me-2"></i>WidelyHR
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <li class="nav-item"><a class="nav-link" href="#features">Features</a></li>
                <li class="nav-item"><a class="nav-link" href="#compare">Compare</a></li>
                <li class="nav-item"><a class="nav-link" href="#pricing">Pricing</a></li>
                <li class="nav-item"><a class="nav-link" href="/demo">Demo</a></li>
                <li class="nav-item"><a class="nav-link" href="#contact">Contact</a></li>
                <li class="nav-item ms-lg-3 mt-2 mt-lg-0">
                    <a href="/login" class="btn btn-outline-primary btn-sm">Login</a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<!-- ═══════════════════════════════════════════════════════════════
     HERO
     ═══════════════════════════════════════════════════════════════ -->
<section class="hero">
    <div class="container text-center">
        <h1>HR & Payroll Made Simple</h1>
        <p class="lead mb-4">
            Attendance tracking, leave management, payroll processing, and employee
            self-service — all in one platform built for Nigerian businesses.
        </p>
        <div class="mt-4">
            <a href="/signup" class="btn btn-accent btn-lg me-3 mb-2 mb-md-0">
                <i class="fas fa-rocket me-2"></i>Start Free Trial
            </a>
            <a href="/demo" class="btn btn-outline-light btn-lg mb-2 mb-md-0">
                <i class="fas fa-play-circle me-2"></i>Book a Demo
            </a>
        </div>
        <p class="small mt-3 opacity-75">No credit card required · 14-day free trial · Cancel anytime</p>
    </div>
</section>

<!-- ═══════════════════════════════════════════════════════════════
     SOCIAL PROOF
     ═══════════════════════════════════════════════════════════════ -->
<section class="section-sm social-proof">
    <div class="container">
        <div class="row text-center g-4">
            <div class="col-6 col-md-3">
                <div class="stat-number">500+</div>
                <div class="stat-label">Nigerian Businesses</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-number">25,000+</div>
                <div class="stat-label">Employees Managed</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-number">₦2B+</div>
                <div class="stat-label">Payroll Processed</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-number">99.9%</div>
                <div class="stat-label">Uptime SLA</div>
            </div>
        </div>
    </div>
</section>

<!-- ═══════════════════════════════════════════════════════════════
     FEATURES
     ═══════════════════════════════════════════════════════════════ -->
<section id="features" class="section">
    <div class="container">
        <h2 class="section-title text-center">Everything You Need to Manage Your Team</h2>
        <p class="section-subtitle text-center">One platform. Every HR function. Built for Nigeria.</p>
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
                <p class="text-muted">Automated payroll runs with PAYE tax, pension, NHF, and NSITF deductions. Payslip generation and direct bank file export.</p>
            </div>
            <div class="col-md-4">
                <div class="feature-icon"><i class="fas fa-mobile-alt"></i></div>
                <h5>Employee Self-Service</h5>
                <p class="text-muted">Employees access payslips, request leave, view attendance, and update profiles — all from any device, anytime.</p>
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

<!-- ═══════════════════════════════════════════════════════════════
     FEATURE COMPARISON TABLE
     ═══════════════════════════════════════════════════════════════ -->
<section id="compare" class="section bg-light">
    <div class="container">
        <h2 class="section-title text-center">Compare Plans</h2>
        <p class="section-subtitle text-center">Choose the plan that fits your team. Upgrade anytime.</p>
        <div class="table-responsive">
            <table class="table comparison-table">
                <thead>
                    <tr>
                        <th style="width: 35%">Feature</th>
                        <th class="text-center">Starter</th>
                        <th class="text-center">Professional</th>
                        <th class="text-center" style="background:#FF6F00;">Enterprise</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong>Price</strong></td>
                        <td class="text-center">₦500/employee/mo</td>
                        <td class="text-center">₦1,000/employee/mo</td>
                        <td class="text-center">Custom</td>
                    </tr>
                    <tr>
                        <td>Minimum employees</td>
                        <td class="text-center">10</td>
                        <td class="text-center">10</td>
                        <td class="text-center">50+</td>
                    </tr>
                    <tr>
                        <td>Companies</td>
                        <td class="text-center">1</td>
                        <td class="text-center">Up to 5</td>
                        <td class="text-center"><i class="fas fa-infinity"></i> Unlimited</td>
                    </tr>
                    <tr>
                        <td>Time & Attendance</td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                    </tr>
                    <tr>
                        <td>Leave Management</td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                    </tr>
                    <tr>
                        <td>Employee Self-Service</td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                    </tr>
                    <tr>
                        <td>Web Clock-In/Out</td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                    </tr>
                    <tr>
                        <td>Mobile Clock App (Android)</td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                    </tr>
                    <tr>
                        <td>Payroll Processing</td>
                        <td class="text-center"><i class="fas fa-minus"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                    </tr>
                    <tr>
                        <td>Statutory Deductions (PAYE, Pension, NHF)</td>
                        <td class="text-center"><i class="fas fa-minus"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                    </tr>
                    <tr>
                        <td>Bank File Export</td>
                        <td class="text-center"><i class="fas fa-minus"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                    </tr>
                    <tr>
                        <td>Biometric Device Integration</td>
                        <td class="text-center"><i class="fas fa-minus"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                    </tr>
                    <tr>
                        <td>Kiosk Mode</td>
                        <td class="text-center"><i class="fas fa-minus"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                    </tr>
                    <tr>
                        <td>GPS Geofencing</td>
                        <td class="text-center"><i class="fas fa-minus"></i></td>
                        <td class="text-center"><i class="fas fa-minus"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                    </tr>
                    <tr>
                        <td>Custom Integrations</td>
                        <td class="text-center"><i class="fas fa-minus"></i></td>
                        <td class="text-center"><i class="fas fa-minus"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                    </tr>
                    <tr>
                        <td>On-Premise Deployment</td>
                        <td class="text-center"><i class="fas fa-minus"></i></td>
                        <td class="text-center"><i class="fas fa-minus"></i></td>
                        <td class="text-center"><i class="fas fa-check"></i></td>
                    </tr>
                    <tr>
                        <td>Dedicated Account Manager</td>
                        <td class="text-center"><i class="fas fa-minus"></i></td>
                        <td class="text-center"><i class="fas fa-minus"></i></td>
                        <td class="text-center"><i class="fas fa-star"></i></td>
                    </tr>
                    <tr>
                        <td>Support</td>
                        <td class="text-center">Email</td>
                        <td class="text-center">Priority</td>
                        <td class="text-center">Dedicated + SLA</td>
                    </tr>
                    <tr class="table-light">
                        <td></td>
                        <td class="text-center"><a href="/signup" class="btn btn-outline-primary btn-sm">Start Trial</a></td>
                        <td class="text-center"><a href="/signup" class="btn btn-primary btn-sm">Start Trial</a></td>
                        <td class="text-center"><a href="/demo" class="btn btn-accent btn-sm">Talk to Sales</a></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</section>

<!-- ═══════════════════════════════════════════════════════════════
     PRICING CARDS
     ═══════════════════════════════════════════════════════════════ -->
<section id="pricing" class="section">
    <div class="container">
        <h2 class="section-title text-center">Simple, Transparent Pricing</h2>
        <p class="section-subtitle text-center">Per-employee pricing that scales with your team. All plans include a 14-day free trial.</p>
        <div class="row g-4 justify-content-center">
            <!-- Starter -->
            <div class="col-md-4">
                <div class="pricing-card h-100 d-flex flex-column">
                    <div>
                        <h5 class="text-uppercase text-muted">Starter</h5>
                        <div class="price">₦500<span class="fs-6">/employee</span></div>
                        <div class="period">per month · min 10 employees</div>
                        <hr>
                        <ul>
                            <li><i class="fas fa-check"></i> Time & Attendance</li>
                            <li><i class="fas fa-check"></i> Leave Management</li>
                            <li><i class="fas fa-check"></i> Employee Self-Service</li>
                            <li><i class="fas fa-check"></i> Web & Mobile Clock-In/Out</li>
                            <li><i class="fas fa-check"></i> 1 Company</li>
                            <li><i class="fas fa-check"></i> Email Support</li>
                        </ul>
                    </div>
                    <a href="/signup" class="btn btn-outline-primary w-100 mt-auto">Start Free Trial</a>
                </div>
            </div>
            <!-- Professional -->
            <div class="col-md-4">
                <div class="pricing-card featured h-100 d-flex flex-column">
                    <div>
                        <span class="badge bg-primary mb-2">Most Popular</span>
                        <h5 class="text-uppercase text-muted">Professional</h5>
                        <div class="price">₦1,000<span class="fs-6">/employee</span></div>
                        <div class="period">per month · min 10 employees</div>
                        <hr>
                        <ul>
                            <li><i class="fas fa-check"></i> Everything in Starter</li>
                            <li><i class="fas fa-check"></i> Payroll + Statutory Deductions</li>
                            <li><i class="fas fa-check"></i> Biometric Device Integration</li>
                            <li><i class="fas fa-check"></i> Kiosk Mode</li>
                            <li><i class="fas fa-check"></i> Up to 5 Companies</li>
                            <li><i class="fas fa-check"></i> Priority Support</li>
                        </ul>
                    </div>
                    <a href="/signup" class="btn btn-primary w-100 mt-auto">Start Free Trial</a>
                </div>
            </div>
            <!-- Enterprise -->
            <div class="col-md-4">
                <div class="pricing-card h-100 d-flex flex-column">
                    <div>
                        <h5 class="text-uppercase text-muted">Enterprise</h5>
                        <div class="price">Custom</div>
                        <div class="period">tailored to your needs</div>
                        <hr>
                        <ul>
                            <li><i class="fas fa-check"></i> Everything in Professional</li>
                            <li><i class="fas fa-check"></i> Unlimited Companies</li>
                            <li><i class="fas fa-check"></i> GPS Geofencing</li>
                            <li><i class="fas fa-check"></i> Custom Integrations</li>
                            <li><i class="fas fa-check"></i> On-Premise Option</li>
                            <li><i class="fas fa-check"></i> Dedicated Account Manager</li>
                        </ul>
                    </div>
                    <a href="/demo" class="btn btn-outline-primary w-100 mt-auto">Talk to Sales</a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ═══════════════════════════════════════════════════════════════
     TESTIMONIALS
     ═══════════════════════════════════════════════════════════════ -->
<section class="section bg-light">
    <div class="container">
        <h2 class="section-title text-center">Trusted by HR Teams Across Nigeria</h2>
        <p class="section-subtitle text-center">See what our customers say about WidelyHR.</p>
        <div class="row g-4">
            <div class="col-md-4">
                <div class="testimonial-card h-100">
                    <div class="mb-2 text-warning">
                        <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                    </div>
                    <p class="quote">
                        "WidelyHR cut our payroll processing time from 3 days to 3 hours. The PAYE tax calculations are always accurate, and our employees love the self-service portal."
                    </p>
                    <div class="mt-3">
                        <div class="author">Funke Adebayo</div>
                        <div class="role">HR Director, Manufacturing Firm (200+ employees)</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="testimonial-card h-100">
                    <div class="mb-2 text-warning">
                        <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                    </div>
                    <p class="quote">
                        "The biometric integration with our ZKTeco devices was seamless. We now have real-time attendance data for all 5 of our branches without any manual entry."
                    </p>
                    <div class="mt-3">
                        <div class="author">Emeka Okafor</div>
                        <div class="role">Operations Manager, Retail Chain</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="testimonial-card h-100">
                    <div class="mb-2 text-warning">
                        <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                    </div>
                    <p class="quote">
                        "Managing leave for 150 employees used to be a nightmare of spreadsheets. Now it's all automated — approvals, balances, everything. My team loves it."
                    </p>
                    <div class="mt-3">
                        <div class="author">Aisha Bello</div>
                        <div class="role">HR Manager, Financial Services</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ═══════════════════════════════════════════════════════════════
     CTA
     ═══════════════════════════════════════════════════════════════ -->
<section class="cta-section section-sm">
    <div class="container text-center">
        <h2 class="mb-2">Ready to Transform Your HR?</h2>
        <p class="mb-4 opacity-75">Start your free trial today — no credit card required. Or book a demo for a personalized walkthrough.</p>
        <div>
            <a href="/signup" class="btn btn-accent btn-lg me-3 mb-2 mb-md-0">
                <i class="fas fa-rocket me-2"></i>Start Free Trial
            </a>
            <a href="/demo" class="btn btn-outline-light btn-lg mb-2 mb-md-0">
                <i class="fas fa-play-circle me-2"></i>Book a Demo
            </a>
        </div>
    </div>
</section>

<!-- ═══════════════════════════════════════════════════════════════
     CONTACT
     ═══════════════════════════════════════════════════════════════ -->
<section id="contact" class="section">
    <div class="container text-center">
        <h2 class="section-title">Get in Touch</h2>
        <p class="section-subtitle">Questions? Our team is here to help.</p>
        <div class="row justify-content-center">
            <div class="col-md-8 col-lg-6">
                <div class="d-flex flex-column flex-md-row justify-content-center gap-3">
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

<!-- ═══════════════════════════════════════════════════════════════
     FOOTER
     ═══════════════════════════════════════════════════════════════ -->
<footer>
    <div class="container">
        <div class="row">
            <div class="col-md-5 mb-3 mb-md-0">
                <h5 class="text-white"><i class="fas fa-users-cog me-2"></i>WidelyHR</h5>
                <p class="small">Smart HR & Payroll for Nigerian Businesses. Built with <i class="fas fa-heart text-danger"></i> in Lagos.</p>
            </div>
            <div class="col-6 col-md-2 mb-3 mb-md-0">
                <h6 class="text-white">Product</h6>
                <a href="#features" class="d-block small mb-1">Features</a>
                <a href="#compare" class="d-block small mb-1">Compare</a>
                <a href="#pricing" class="d-block small mb-1">Pricing</a>
                <a href="/demo" class="d-block small">Demo</a>
            </div>
            <div class="col-6 col-md-2 mb-3 mb-md-0">
                <h6 class="text-white">Resources</h6>
                <a href="/clock-app-setup" class="d-block small mb-1">Clock App</a>
                <a href="/downloads" class="d-block small mb-1">Downloads</a>
                <a href="#contact" class="d-block small">Support</a>
            </div>
            <div class="col-md-3">
                <h6 class="text-white">Company</h6>
                <a href="#contact" class="d-block small mb-1">Contact</a>
                <a href="/login" class="d-block small mb-1">Login</a>
                <a href="/signup" class="d-block small">Sign Up</a>
            </div>
        </div>
        <hr class="border-secondary mt-4 mb-3">
        <p class="small text-center mb-0">&copy; {{ date('Y') }} WidelyHR. All rights reserved.</p>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
