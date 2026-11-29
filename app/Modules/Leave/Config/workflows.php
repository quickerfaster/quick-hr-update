<?php

return [
    'leave_request' => [
        'label' => 'Leave Request Approval',
        'name' => 'Leave Request Approval',
        'entity_type' => 'LeaveRequest',
        'initiators' => ['employee', 'hr_manager', 'super_admin'],
        'steps' => [
            [
                'name' => 'Manager Review',
                'step_type' => 'approval',
                'approval_mode' => 'any',
                'roles' => ['employee_manager', 'hr_manager'],
            ],
            [
                'name' => 'HR Authorization',
                'step_type' => 'approval',
                'approval_mode' => 'any',
                'roles' => ['hr_manager', 'super_admin'],
            ],
        ],
        'notifications' => [
            'enabled' => true,
            'types' => [
                'submitted' => 'leave_request.workflow_submitted',
                'approved' => 'leave_request.workflow_approved',
                'rejected' => 'leave_request.workflow_rejected',
                'recalled' => 'leave_request.workflow_recalled',
                'cancelled' => 'leave_request.workflow_cancelled',
                'submitted_initiator' => 'leave_request.workflow_submitted_initiator',
                'stage_advanced' => 'leave_request.workflow_stage_advanced',
                'workflow_completed' => 'leave_request.workflow_completed',
            ],
        ],
    ],
];
