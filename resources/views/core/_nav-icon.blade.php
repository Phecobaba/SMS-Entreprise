@php
    $icon = match ($label) {
        'Dashboard' => 'layout-dashboard',
        'Exams', 'My Exams', 'CBT' => 'device-laptop',
        'Results' => 'report',
        'Academics', 'Classes' => 'school',
        'Bulk subjects' => 'book',
        'Teacher assignments', 'Subject teachers', 'Assign subject teachers' => 'clipboard-list',
        'Promotion' => 'arrow-up',
        'Assignments' => 'clipboard-list',
        'Attendance', 'Alerts' => 'calendar-check',
        'Fees', 'Payments', 'Receipts' => 'wallet',
        'E-Notes' => 'notebook',
        'My profile' => 'user',
        'Notifications' => 'bell',
        'Admissions' => 'plus',
        'Staff HR' => 'user',
        'Students' => 'user',
        'Registration numbers' => 'list-check',
        'School Profile' => 'school',
        default => 'info-circle',
    };
@endphp
<x-icon :name="$icon" />
