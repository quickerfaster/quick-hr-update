<x-qf::navigation-layout configKey="attendance.kiosk_device" context="devices" moduleName="attendance" :overrides=[]>
    <div class="mb-3 d-flex justify-content-end">
        <a href="/downloads/widelyhr-kiosk-app.apk" class="btn btn-sm btn-outline-primary">
            <i class="fas fa-download me-1"></i> Download Kiosk APK
        </a>
    </div>
    <livewire:qf.data-table configKey="attendance.kiosk_device" />
</x-qf::navigation-layout>
