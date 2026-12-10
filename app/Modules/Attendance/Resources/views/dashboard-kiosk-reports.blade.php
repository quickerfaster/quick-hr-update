<x-qf::navigation-layout
    configKey="attendance.dashboards.dashboard_kiosk_reports"
    context="devices"
    moduleName="attendance"
    :overrides="[
        'top_bar' => ['enabled' => true],
        'breadcrumb' => ['enabled' => false],
        'title' => ['enabled' => false],
        'titleRow' => ['enabled' => false],
        'context_menu' => ['enabled' => true],
    ]"
>
    <livewire:qf.dashboard config-key="attendance.dashboards.dashboard_kiosk_reports" />
</x-qf::navigation-layout>
