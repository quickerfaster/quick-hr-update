<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Request a Demo — WidelyHR</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #1565C0;
            --primary-dark: #0D47A1;
            --accent: #FF6F00;
        }
        body { font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; background: #f8f9fa; }
        .demo-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 60px 0 40px;
        }
        .demo-header h1 { font-weight: 800; }
        .form-card {
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 24px rgba(0,0,0,0.08);
            padding: 40px;
            margin-top: -30px;
            position: relative;
        }
        .navbar { background: white; box-shadow: 0 1px 4px rgba(0,0,0,0.08); }
        .navbar-brand { font-weight: 700; color: var(--primary) !important; }
        .btn-primary { background: var(--primary); border-color: var(--primary); }
        .btn-primary:hover { background: var(--primary-dark); }
        .btn-accent { background: var(--accent); border-color: var(--accent); color: white; }
        .btn-accent:hover { background: #E65100; color: white; }
        .benefit-item { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 16px; }
        .benefit-icon {
            width: 40px; height: 40px;
            background: rgba(21,101,192,0.1);
            border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            color: var(--primary); flex-shrink: 0;
        }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg sticky-top">
    <div class="container">
        <a class="navbar-brand" href="/">
            <i class="fas fa-users-cog me-2"></i>WidelyHR
        </a>
        <div class="ms-auto">
            <a href="/signup" class="btn btn-outline-primary btn-sm">Start Free Trial</a>
        </div>
    </div>
</nav>

<section class="demo-header">
    <div class="container text-center">
        <h1>See WidelyHR in Action</h1>
        <p class="lead opacity-75 mb-0">Fill out the form below and our team will give you a personalized walkthrough.</p>
    </div>
</section>

<section class="pb-5">
    <div class="container">
        <div class="form-card">
            <div class="row">
                <div class="col-lg-7">
                    <h4 class="mb-4">Request a Demo</h4>
                    <livewire:demo-request-form />
                </div>
                <div class="col-lg-5">
                    <div class="ps-lg-4 mt-4 mt-lg-0">
                        <h5 class="mb-3">What to Expect</h5>
                        <div class="benefit-item">
                            <div class="benefit-icon"><i class="fas fa-video"></i></div>
                            <div>
                                <strong>Personalized Walkthrough</strong>
                                <p class="text-muted small mb-0">A product specialist will show you how WidelyHR fits your specific needs.</p>
                            </div>
                        </div>
                        <div class="benefit-item">
                            <div class="benefit-icon"><i class="fas fa-clock"></i></div>
                            <div>
                                <strong>30-45 Minutes</strong>
                                <p class="text-muted small mb-0">Focused demo covering the features you care about most.</p>
                            </div>
                        </div>
                        <div class="benefit-item">
                            <div class="benefit-icon"><i class="fas fa-comments"></i></div>
                            <div>
                                <strong>Q&A Session</strong>
                                <p class="text-muted small mb-0">Get answers to your questions about pricing, setup, and integrations.</p>
                            </div>
                        </div>
                        <div class="benefit-item">
                            <div class="benefit-icon"><i class="fas fa-rocket"></i></div>
                            <div>
                                <strong>No Obligation</strong>
                                <p class="text-muted small mb-0">Just a conversation to see if WidelyHR is right for your team.</p>
                            </div>
                        </div>

                        <hr class="my-4">
                        <h5 class="mb-3">Prefer to Explore Now?</h5>
                        <p class="text-muted small mb-3">Start a free 14-day trial — no credit card required.</p>
                        <a href="/signup" class="btn btn-outline-primary w-100">
                            <i class="fas fa-rocket me-2"></i>Start Free Trial
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<footer style="background: #1a1a2e; color: #aaa; padding: 30px 0;">
    <div class="container">
        <div class="row">
            <div class="col-12 text-center">
                <p class="small mb-0">&copy; {{ date('Y') }} WidelyHR. All rights reserved.</p>
            </div>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
