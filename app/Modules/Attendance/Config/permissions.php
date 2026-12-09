<?php

/**
 * Attendance Module — Permission Configuration
 *
 * Declares domain-specific permissions beyond the auto-generated
 * model-based CRUD permissions.
 *
 * @see \QuickerFaster\UILibrary\Services\AccessControl\AccessControlPermissionService
 */
return [

    'extra' => [
        'clock_in',
        'clock_out',
        'recalculate_attendance',
        'view_third_party_device',
        'create_third_party_device',
        'edit_third_party_device',
        'delete_third_party_device',
    ],

];
