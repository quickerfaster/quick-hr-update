<x-qf::navigation-layout configKey="attendance.third_party_device" context="devices" moduleName="attendance" :overrides=[]>
    <div class="alert alert-info d-flex align-items-center mb-3" role="alert">
        <i class="fas fa-info-circle me-2 fa-lg"></i>
        <div>
            <strong>Third-Party Device Setup:</strong>
            1. <strong>Add</strong> a new device below (ZKTeco, Hikvision, or DES) &rarr;
            2. Copy the auto-generated <strong>API Key</strong> &rarr;
            3. On the device's settings screen, enter the <strong>Server URL</strong> and <strong>API Key</strong>:
            <br>
            <span class="badge bg-secondary me-2">ZKTeco</span> Cloud Server Settings menu
            <span class="badge bg-secondary me-2">Hikvision</span> Network &rarr; HTTP Listening
            <span class="badge bg-secondary">DES</span> Same as ZKTeco (if compatible)
            <br>
            <strong>Server URL:</strong> <code>{{ request()->getSchemeAndHttpHost() }}/api/devices/zkteco/iclock/cdata</code>
        </div>
    </div>
    <livewire:qf.data-table configKey="attendance.third_party_device" />
</x-qf::navigation-layout>
