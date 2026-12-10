<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clock App Setup — WidelyHR</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <style>
        body { background: #f8f9fa; }
        .setup-card { max-width: 500px; margin: 40px auto; }
        .qr-container { background: white; padding: 24px; border-radius: 12px; text-align: center; }
        .qr-container img { max-width: 280px; }
        .server-url {
            background: #e9ecef;
            padding: 10px 16px;
            border-radius: 8px;
            font-family: monospace;
            font-size: 16px;
            word-break: break-all;
            user-select: all;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card setup-card shadow-sm">
            <div class="card-body text-center p-4">
                <h4 class="card-title mb-3">📱 Clock App Setup</h4>
                <p class="text-muted mb-4">
                    1. Install the WidelyHR Clock App on your phone<br>
                    2. Open the app<br>
                    3. Tap the <strong>QR icon</strong> next to "Server URL"<br>
                    4. Scan the code below
                </p>

                <div class="qr-container mb-3">
                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=280x280&data={{ urlencode(request()->getSchemeAndHttpHost()) }}"
                         alt="QR Code for server URL"
                         class="img-fluid">
                </div>

                <p class="text-muted small mb-2">Or type this server URL manually:</p>
                <div class="server-url mb-3" onclick="copyUrl()" title="Click to copy">
                    {{ request()->getSchemeAndHttpHost() }}
                </div>
                <button class="btn btn-sm btn-outline-secondary" onclick="copyUrl()">
                    <i class="fas fa-copy"></i> Copy URL
                </button>

                <hr class="my-4">

                <p class="text-muted small mb-0">
                    Don't have the app yet?<br>
                    <a href="/downloads/widelyhr-clock-app.apk" class="btn btn-primary btn-sm mt-2">
                        Download Clock App
                    </a>
                </p>
            </div>
        </div>
    </div>

    <script>
        function copyUrl() {
            const url = '{{ request()->getSchemeAndHttpHost() }}';
            navigator.clipboard.writeText(url).then(() => {
                alert('Server URL copied: ' + url);
            });
        }
    </script>
</body>
</html>
