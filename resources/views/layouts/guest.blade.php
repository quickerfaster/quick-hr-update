<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up — WidelyHR</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    @livewireStyles
    <style>
        body { background: #f8f9fa; min-height: 100vh; }
        .signup-container { max-width: 700px; margin: 40px auto; }
        .step-indicator {
            display: flex; justify-content: center; margin-bottom: 32px;
        }
        .step-dot {
            width: 36px; height: 36px; border-radius: 50%;
            background: #e0e0e0; color: #666;
            display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 14px;
            margin: 0 4px;
        }
        .step-dot.active { background: #1565C0; color: white; }
        .step-dot.done { background: #2E7D32; color: white; }
        .step-line {
            width: 40px; height: 2px; background: #e0e0e0;
            align-self: center;
        }
        .step-line.done { background: #2E7D32; }
    </style>
</head>
<body>
    <div class="signup-container">
        <div class="text-center mb-4">
            <a href="/" class="text-decoration-none">
                <h4 class="text-primary"><i class="fas fa-users-cog me-2"></i>WidelyHR</h4>
            </a>
        </div>
        {{ $slot }}
    </div>
    @livewireScripts
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
