<!DOCTYPE html>
<html>
<head>
    <title>Kiosk Activation QR Code</title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, sans-serif; text-align: center; padding: 30px; background: #f8f9fa; }
        h3 { margin-bottom: 5px; color: #333; }
        .device-name { color: #666; margin-bottom: 20px; }
        .qr-container { background: white; padding: 24px; display: inline-block; border-radius: 12px; box-shadow: 0 2px 12px rgba(0,0,0,.08); margin-bottom: 20px; }
        .code-box { display: flex; align-items: center; justify-content: center; gap: 12px; margin-bottom: 10px; }
        code { background: #eee; padding: 10px 20px; border-radius: 6px; font-size: 18px; font-family: monospace; cursor: pointer; }
        .btn-group { display: flex; gap: 10px; justify-content: center; margin-top: 15px; flex-wrap: wrap; }
        .btn {
            display: inline-block; padding: 10px 20px; border-radius: 8px; text-decoration: none;
            font-size: 14px; font-weight: 600; cursor: pointer; border: none; transition: opacity .2s;
        }
        .btn:hover { opacity: 0.85; }
        .btn-primary { background: #4CAF50; color: white; }
        .btn-secondary { background: #2196F3; color: white; }
        .btn-outline { background: white; color: #333; border: 1px solid #ddd; }
        .copied-toast { color: #4CAF50; font-size: 13px; display: none; margin-top: 8px; }
        .copied-toast.show { display: block; }
        .hint { color: #888; font-size: 13px; margin-top: 15px; }
    </style>
</head>
<body>
    @php
        $device = \App\Modules\Attendance\Models\KioskDevice::find(request()->route('id'));
        if (!$device) { echo '<h3>Device not found</h3>'; exit; }
        $code = $device->activation_code;
        // Build the full activation URL using the actual request host (not APP_URL which may be localhost)
        $baseUrl = request()->getSchemeAndHttpHost();
        $qrContent = "{$baseUrl}/activate?code={$code}";
    @endphp

    <h3>📱 Kiosk Activation QR Code</h3>
    <p class="device-name">Device: <strong>{{ $device->device_name ?? 'Unnamed' }}</strong></p>

    <div class="qr-container">
        <div id="qrcode"></div>
    </div>

    <p style="color: #666; margin-bottom: 8px;">Activation Code:</p>
    <div class="code-box">
        <code id="activationCode" onclick="copyCode()" title="Click to copy">{{ $code }}</code>
    </div>
    <span class="copied-toast" id="copiedMsg">✅ Copied to clipboard!</span>

    <div class="btn-group">
        <button class="btn btn-primary" onclick="downloadQR()">⬇ Download QR (PNG)</button>
        <button class="btn btn-secondary" onclick="window.print()">🖨 Print</button>
        <button class="btn btn-outline" onclick="copyCode()">📋 Copy Code</button>
    </div>

    <p class="hint">
        Scan this QR code from the WidelyHR Kiosk app during activation setup.<br>
        Or manually enter: <strong>{{ $code }}</strong>
    </p>

    <script>
        // Generate QR code
        const qrCode = new QRCode(document.getElementById("qrcode"), {
            text: "{{ $qrContent }}",
            width: 280,
            height: 280,
            colorDark: "#000000",
            colorLight: "#ffffff",
        });

        // Download QR as PNG
        function downloadQR() {
            const canvas = document.querySelector('#qrcode canvas');
            if (!canvas) { alert('QR code not ready yet. Please wait.'); return; }
            const link = document.createElement('a');
            link.download = 'kiosk-qr-{{ $code }}.png';
            link.href = canvas.toDataURL('image/png');
            link.click();
        }

        // Copy activation code to clipboard
        function copyCode() {
            const code = "{{ $code }}";
            navigator.clipboard.writeText(code).then(() => {
                const toast = document.getElementById('copiedMsg');
                toast.classList.add('show');
                setTimeout(() => toast.classList.remove('show'), 2000);
            });
        }
    </script>
</body>
</html>
