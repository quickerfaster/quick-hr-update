<x-qf::navigation-layout configKey="attendance.kiosk_device" context="devices" moduleName="attendance" :overrides=[]>
    <div class="alert alert-info d-flex align-items-center mb-3" role="alert">
        <i class="fas fa-info-circle me-2 fa-lg"></i>
        <div>
            <strong>Kiosk Setup:</strong>
            1. Download & install the APK on the tablet &rarr;
            2. Open the app &rarr;
            3. Enter the <strong>activation code</strong> shown in the table below, or tap <strong>"Scan QR"</strong> on the tablet and point it at the QR code (click the QR icon on any kiosk row).
            <br>
            <a href="/downloads/widelyhr-kiosk-app.apk" class="btn btn-sm btn-outline-primary mt-2">
                <i class="fas fa-download me-1"></i> Download Kiosk APK
            </a>
        </div>
    </div>
    <livewire:qf.data-table configKey="attendance.kiosk_device" />
</x-qf::navigation-layout>
