<x-qf::navigation-layout configKey="attendance.kiosk_device" context="devices" moduleName="attendance" :overrides=[]>
    <div class="alert alert-info mb-3" role="alert">
        <i class="fas fa-info-circle me-2 fa-lg"></i>
        <strong>Kiosk Setup:</strong>
        <ol class="mb-2 mt-1 small">
            <li><strong>Download</strong> & install the APK on the tablet</li>
            <li>Open the app — it will ask for a <strong>Server URL</strong> and <strong>Activation Code</strong></li>
            <li><strong>Server URL:</strong> <code>{{ request()->getSchemeAndHttpHost() }}</code>
                <button class="btn btn-sm btn-link p-0 ms-1" onclick="navigator.clipboard.writeText('{{ request()->getSchemeAndHttpHost() }}')" title="Copy URL">
                    <i class="fas fa-copy"></i>
                </button>
            </li>
            <li><strong>Activation Code:</strong> Use the code from the table below, <strong>or</strong> tap <em>"Scan QR"</em> on the tablet and point it at the QR code (click the <i class="fas fa-qrcode"></i> icon on any kiosk row)</li>
        </ol>
        <a href="/downloads/widelyhr-kiosk-app.apk" class="btn btn-sm btn-outline-primary">
            <i class="fas fa-download me-1"></i> Download Kiosk APK
        </a>
    </div>
    <livewire:qf.data-table configKey="attendance.kiosk_device" />
</x-qf::navigation-layout>
