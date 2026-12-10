<?php

return [
  'model' => 'App\Modules\Attendance\Models\DeviceRegistration',
  'defaultSort' => ['field' => 'last_login_at', 'direction' => 'desc'],

    'fieldDefinitions' => [
        'device_id' => [
            'display' => 'inline',
            'fillable' => true,
            'field_type' => 'string',
            'label' => 'Device ID',
            'validation' => 'required|string|max:255',
            'filterable' => true,
            'searchable' => true,
            'editable' => false,
        ],
        'employee_id' => [
            'display' => 'inline',
            'fillable' => true,
            'field_type' => 'livewire-searchable-select',
            'label' => 'Employee',
            'validation' => 'required|exists:employees,id',
            'filterable' => true,
            'searchable' => true,
            'editable' => false,
            'relationship' => [
                'model' => 'App\Modules\Hr\Models\Employee',
                'type' => 'belongsTo',
                'display_field' => 'first_name',
                'dynamic_property' => 'employee',
                'foreign_key' => 'employee_id',
                'inlineAdd' => false,
            ],
            'options' => [
                'model' => 'App\Modules\Hr\Models\Employee',
                'column' => 'first_name,last_name',
                'hintField' => 'employee_number',
            ],
        ],
        'employee_number' => [
            'display' => 'inline',
            'fillable' => true,
            'field_type' => 'string',
            'label' => 'Employee Number',
            'validation' => 'nullable|string|max:255',
            'filterable' => true,
            'searchable' => true,
            'editable' => false,
        ],
        'last_login_at' => [
            'display' => 'inline',
            'fillable' => true,
            'field_type' => 'datepicker',
            'label' => 'Last Login',
            'validation' => 'nullable|date',
            'filterable' => true,
            'editable' => false,
        ],
        'is_active' => [
            'display' => 'inline',
            'fillable' => true,
            'field_type' => 'boolcheckbox',
            'label' => 'Active',
            'validation' => 'boolean',
            'filterable' => true,
            'editable' => false,
        ],
    ],

    'fieldGroups' => [
        'Device Info' => ['device_id', 'employee_id', 'employee_number', 'last_login_at', 'is_active'],
    ],

    'moreActions' => [
        '0' => [
            'title' => '🔓 Unbind Device',
            'icon' => 'fas fa-unlink',
            'url' => '/attendance/device-registrations/{id}/unbind',
            'method' => 'DELETE',
            'confirm' => 'Are you sure you want to unbind this device? The employee will need to re-register their device.',
        ],
    ],

    'switchViews' => [
        'default' => 'table',
        'table' => ['enabled' => true],
    ],

    'relations' => [],
];
