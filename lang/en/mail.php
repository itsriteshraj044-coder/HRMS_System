<?php

return [
    'greeting' => 'Hello :name,',
    'ignore' => 'If you were not expecting this email, you can ignore it.',
    'invitation' => [
        'subject' => 'You have been invited to :company',
        'line' => 'You have been invited to join :company.',
        'line_by' => ':inviter has invited you to join :company.',
        'action' => 'Accept invitation',
        'expiry' => 'This invitation expires in :hours hours.',
    ],
    'reset' => [
        'subject' => 'Reset your password',
        'line' => 'We received a request to reset the password for your account.',
        'action' => 'Reset password',
        'expiry' => 'This link expires in :minutes minutes.',
    ],
    'new_sign_in' => [
        'subject' => 'New sign-in to :workspace',
        'line' => 'Your account was just used to sign in to :workspace from a device we have not seen before.',
        'details' => 'Time: :time · IP address: :ip · Device: :device',
        'advice' => 'If this was you, no action is needed. If not, reset your password immediately and sign out your other devices.',
    ],
    'staff' => [
        'subject' => 'Your :product platform account',
        'line' => 'An account has been created for you on the :product platform administration panel.',
        'action' => 'Set your password',
        'mfa' => 'You will be asked to set up two-factor authentication when you first sign in.',
        'expiry' => 'This link expires in :minutes minutes. Ask a Super Admin to resend it if it expires.',
    ],
    'locked' => [
        'subject' => 'Your account was temporarily locked',
        'line' => 'After several failed sign-in attempts (latest from IP :ip), your account has been locked for :minutes minutes.',
        'advice' => 'If this was not you, we recommend resetting your password and enabling two-factor authentication.',
    ],
];
