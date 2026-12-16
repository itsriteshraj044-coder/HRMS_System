<?php

return [
    'security' => [
        'title' => 'Account security',
        'subtitle' => 'Manage your password and signed-in devices.',
    ],
    'password' => [
        'title' => 'Password',
        'last_changed' => 'Last changed :when',
        'never_changed' => 'Never changed',
        'current' => 'Current password',
        'new' => 'New password',
        'confirm' => 'Confirm new password',
        'submit' => 'Update password',
        'updated' => 'Password updated. Your other devices have been signed out.',
        'same' => 'Choose a password different from your current one.',
        'must_change' => 'Your administrator set a temporary password for you. Choose your own password to continue.',
    ],
    'sessions' => [
        'title' => 'Signed-in devices',
        'description' => 'Devices currently signed in to your account.',
        'this_device' => 'This device',
        'last_active' => 'Last active :when',
        'revoke' => 'Sign out',
        'revoke_others' => 'Sign out all other devices',
        'revoked' => 'That device has been signed out.',
        'revoked_others' => ':count other device(s) signed out.',
        'unsupported' => 'Device management requires the database session driver.',
        'unknown_device' => 'Unknown device',
    ],
    'history' => [
        'title' => 'Recent security activity',
        'empty' => 'No activity recorded yet.',
        'events' => [
            'login_succeeded' => 'Signed in',
            'login_failed' => 'Failed sign-in attempt',
            'account_locked' => 'Account temporarily locked',
            'mfa_succeeded' => 'Two-factor verification passed',
            'mfa_failed' => 'Two-factor verification failed',
            'logout' => 'Signed out',
            'password_reset' => 'Password reset',
            'password_changed' => 'Password changed',
            'session_revoked' => 'Device signed out',
            'new_device' => 'Sign-in from a new device',
        ],
    ],
];
