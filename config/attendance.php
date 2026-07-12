<?php

return [
    'allow_unassigned_interventions' => (bool) env('ATTENDANCE_ALLOW_UNASSIGNED', true),
    'allow_missing_gps' => (bool) env('ATTENDANCE_ALLOW_MISSING_GPS', true),
    'reject_outside_radius' => (bool) env('ATTENDANCE_REJECT_OUTSIDE_RADIUS', false),
    'poor_accuracy_meters' => 100,
];
