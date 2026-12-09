<?php

/**
 * Third-Party Biometric Devices — Data Table Config
 *
 * Config key: attendance.third_party_device
 *
 * Manages ZKTeco, Hikvision, and DES clocking devices that push
 * attendance punches directly to the SaaS API.
 */
return [
    'model' => 'App\\Modules\\Attendance\\Models\\ThirdPartyDevice',
    'fieldDefinitions' => [
        'device_type' => [
            'display' => 'inline',
            'fillable' => true,
            'field_type' => 'select',
            'label' => 'Device Type',
            'validation' => 'required|string|in:zkteco,hikvision,des',
            'options' => [
                'zkteco'    => 'ZKTeco',
                'hikvision' => 'Hikvision',
                'des'       => 'DES',
            ],
            'filterable' => true,
        ],
        'device_serial' => [
            'display' => 'inline',
            'fillable' => true,
            'field_type' => 'string',
            'label' => 'Serial Number',
            'validation' => 'required|string|max:255|unique:third_party_devices,device_serial',
            'filterable' => true,
            'searchable' => true,
        ],
        'device_name' => [
            'display' => 'inline',
            'fillable' => true,
            'field_type' => 'string',
            'label' => 'Device Name',
            'validation' => 'nullable|string|max:255',
            'filterable' => true,
            'searchable' => true,
        ],
        'device_model' => [
            'display' => 'inline',
            'fillable' => true,
            'field_type' => 'string',
            'label' => 'Model',
            'validation' => 'nullable|string|max:255',
            'filterable' => true,
        ],
        'protocol' => [
            'display' => 'inline',
            'fillable' => true,
            'field_type' => 'select',
            'label' => 'Protocol',
            'validation' => 'required|string|in:iclock,isapi,isup,zkteco_tcp',
            'options' => [
                'iclock'     => 'ZKTeco ADMS (ICLOCK)',
                'isapi'      => 'Hikvision ISAPI (HTTP)',
                'isup'       => 'Hikvision ISUP (TCP)',
                'zkteco_tcp' => 'ZKTeco TCP (Port 4370)',
            ],
            'filterable' => true,
        ],
        'status' => [
            'display' => 'inline',
            'fillable' => true,
            'field_type' => 'select',
            'label' => 'Status',
            'validation' => 'required|string|in:pending,active,suspended,decommissioned',
            'options' => [
                'pending'        => '⏳ Pending',
                'active'         => '🟢 Active',
                'suspended'      => '🟡 Suspended',
                'decommissioned' => '🔴 Decommissioned',
            ],
            'filterable' => true,
        ],
        'location_id' => [
            'display' => 'inline',
            'fillable' => true,
            'field_type' => 'select',
            'label' => 'Location',
            'validation' => 'nullable|exists:locations,id',
            'options' => [
                'model' => 'App\\Modules\\Hr\\Models\\Location',
                'column' => 'name',
            ],
            'filterable' => true,
        ],
        'firmware_version' => [
            'display' => 'inline',
            'fillable' => false,
            'field_type' => 'string',
            'label' => 'Firmware',
            'validation' => 'nullable|string|max:50',
        ],
        'last_seen_at' => [
            'display' => 'inline',
            'fillable' => false,
            'field_type' => 'datetimepicker',
            'label' => 'Last Seen',
            'validation' => 'nullable|date',
        ],
        'api_key' => [
            'display' => 'none',
            'fillable' => false,
            'field_type' => 'string',
            'label' => 'API Key',
            'validation' => 'nullable|string|max:64',
        ],
        'config' => [
            'display' => 'none',
            'fillable' => false,
            'field_type' => 'json',
            'label' => 'Config',
            'validation' => 'nullable',
        ],
    ],
];
