<?php

return [
    'title' => 'Visitors',
    'today' => 'Today',
    'none' => 'No visitors for this day.',
    'new' => 'Register visitor',
    'invite' => 'Pre-register my visitor',
    'statuses' => ['expected' => 'Expected', 'checked_in' => 'On site', 'checked_out' => 'Left', 'cancelled' => 'Cancelled'],
    'fields' => [
        'name' => 'Visitor name', 'company' => 'Company', 'email' => 'Email', 'phone' => 'Phone', 'purpose' => 'Purpose of visit',
        'expected_at' => 'Expected at (company time zone)', 'host' => 'Host', 'branch' => 'Location', 'badge_number' => 'Badge no.',
    ],
    'check_in_now' => 'Walk-in: check in now',
    'check_in' => 'Check in',
    'check_out' => 'Check out',
    'cancel' => 'Cancel',
    'host' => 'Host: :name',
    'in_at' => 'In :time',
    'out_at' => 'Out :time',
    'saved' => 'Visitor registered.',
    'checked_in' => 'Visitor checked in; host notified.',
    'checked_out' => 'Visitor checked out.',
    'cancelled' => 'Visit cancelled.',
    'privacy' => 'Visitor details are kept for the front-desk log only.',
    'errors' => [
        'not_expected' => 'This visit is not in the expected state.',
        'not_in' => 'This visitor is not checked in.',
    ],
];
