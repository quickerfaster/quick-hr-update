<?php

/**
 * HR Module — User Feedback (Complaints View)
 *
 * Config key: hr.user_feedback
 *
 * Read-only data table for HR managers to review employee complaints
 * scoped to their company. Only shows 'complaint' category items.
 * Status changes and resolution are handled by admins via /admin/user-feedback.
 */
return [
    'model' => 'QuickerFaster\\UILibrary\\Models\\UserFeedback',
    'fieldDefinitions' => [
        'category' => [
            'display' => 'inline',
            'field_type' => 'select',
            'label' => 'Category',
            'options' => [
                'issue'      => '🐛 Report Issue',
                'suggestion' => '💡 Suggest Feature',
                'question'   => '❓ Ask Question',
                'complaint'  => '⚠️ File Complaint',
            ],
            'filterable' => true,
        ],
        'subject' => [
            'display' => 'inline',
            'field_type' => 'string',
            'label' => 'Subject',
            'searchable' => true,
        ],
        'description' => [
            'display' => 'inline',
            'field_type' => 'textarea',
            'label' => 'Description',
        ],
        'is_anonymous' => [
            'display' => 'inline',
            'field_type' => 'checkbox',
            'label' => 'Anonymous',
            'filterable' => true,
        ],
        'user_id' => [
            'display' => 'inline',
            'field_type' => 'select',
            'label' => 'Submitted By',
            'help_text' => 'Hidden for anonymous complaints',
            'relationship' => [
                'model' => config('ui-library.user.model', 'App\\Models\\User'),
                'type' => 'belongsTo',
                'display_field' => 'name',
                'dynamic_property' => 'user',
                'foreign_key' => 'user_id',
            ],
        ],
        'status' => [
            'display' => 'inline',
            'field_type' => 'select',
            'label' => 'Status',
            'options' => [
                'new'         => 'New',
                'reviewed'    => 'Reviewed',
                'in_progress' => 'In Progress',
                'resolved'    => 'Resolved',
                'closed'      => 'Closed',
            ],
            'filterable' => true,
        ],
        'admin_notes' => [
            'display' => 'inline',
            'field_type' => 'textarea',
            'label' => 'Admin Notes',
        ],
        'resolved_by' => [
            'display' => 'inline',
            'field_type' => 'select',
            'label' => 'Resolved By',
            'relationship' => [
                'model' => config('ui-library.user.model', 'App\\Models\\User'),
                'type' => 'belongsTo',
                'display_field' => 'name',
                'dynamic_property' => 'resolver',
                'foreign_key' => 'resolved_by',
            ],
        ],
        'resolved_at' => [
            'display' => 'inline',
            'field_type' => 'datetimepicker',
            'label' => 'Resolved At',
        ],
        'created_at' => [
            'display' => 'inline',
            'field_type' => 'datetimepicker',
            'label' => 'Submitted At',
            'filterable' => true,
        ],
    ],
    'hiddenFields' => [
        'onTable' => [
            '0' => 'description',
        ],
        'onNewForm' => [],
        'onEditForm' => [],
        'onQuery' => [],
    ],
    'simpleActions' => [
        '0' => 'show',
    ],
    'isTransaction' => false,
    'crudType' => 'drawers',
    'includeControllers' => false,
    'tableDefaultFields' => [
        '0' => 'status',
        '1' => 'subject',
        '2' => 'category',
        '3' => 'is_anonymous',
        '4' => 'created_at',
    ],
    'addRoutes' => false,
    'dispatchEvents' => false,
    'controls' => [
        'addButton' => false,
        'files' => [
            'export' => [
                '0' => 'csv',
                '1' => 'xls',
            ],
            'print' => false,
        ],
        'perPage' => [
            '0' => 10,
            '1' => 25,
            '2' => 50,
        ],
        'search' => true,
        'showHideColumns' => true,
        'filterColumns' => true,
        'editable' => false,
        'softDelete' => false,
        'restore' => false,
        'forceDelete' => false,
        'trashView' => false,
        'bulkActions' => [
            'export' => [
                '0' => 'csv',
                '1' => 'xls',
            ],
        ],
    ],
    'fieldGroups' => [
        'details' => [
            'title' => 'Complaint Details',
            'groupType' => 'hr',
            'icon' => 'fas fa-info-circle',
            'fields' => [
                '0' => 'category',
                '1' => 'subject',
                '2' => 'description',
                '3' => 'is_anonymous',
                '4' => 'user_id',
            ],
        ],
        'resolution' => [
            'title' => 'Resolution',
            'groupType' => 'hr',
            'icon' => 'fas fa-check-circle',
            'fields' => [
                '0' => 'status',
                '1' => 'admin_notes',
                '2' => 'resolved_by',
                '3' => 'resolved_at',
            ],
        ],
    ],
    'switchViews' => [
        'default' => 'list',
        'list' => [
            'enabled' => true,
            'titleFields' => [
                '0' => 'subject',
            ],
            'subtitleFields' => [
                '0' => 'category',
            ],
            'contentFields' => [
                '0' => 'status',
                '1' => 'is_anonymous',
                '2' => 'created_at',
            ],
            'badgeField' => 'status',
            'badgeColors' => [
                'new'         => 'danger',
                'reviewed'    => 'warning',
                'in_progress' => 'info',
                'resolved'    => 'success',
                'closed'      => 'secondary',
            ],
        ],
        'table' => [
            'enabled' => true,
        ],
    ],
];
