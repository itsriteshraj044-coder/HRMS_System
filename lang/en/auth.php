<?php

return [
    // Framework keys
    'failed' => 'These credentials do not match our records.',
    'password' => 'The password is incorrect.',
    'throttle' => 'Too many attempts. Please try again in :seconds seconds.',

    // Generic responses (never reveal whether an account exists)
    'throttle_generic' => 'Too many sign-in attempts. Please wait a few minutes and try again.',
    'reset_link_generic' => 'If an account with that email can sign in here, a password reset link is on its way.',
    'reset_invalid' => 'This password reset link is invalid or has expired.',
    'password_reset_done' => 'Your password has been reset. You can now sign in.',
    'signed_out' => 'You have been signed out.',
    'unauthenticated' => 'Please sign in to continue.',
    'access_revoked' => 'Your access to this workspace is no longer active.',
    'mfa_invalid' => 'That code is not valid. Try again or use a recovery code.',
    'mfa_expired' => 'Your sign-in session expired. Please sign in again.',
    'invitation_welcome' => 'Welcome to :company!',

    'login' => [
        'title' => 'Sign in',
        'tenant_heading' => 'Sign in to :company',
        'platform_heading' => 'Platform administration',
        'platform_subtitle' => 'Restricted to authorised platform staff.',
        'email' => 'Work email',
        'password' => 'Password',
        'submit' => 'Sign in',
        'forgot' => 'Forgot password?',
    ],
    'mfa' => [
        'title' => 'Two-factor verification',
        'subtitle' => 'Enter the 6-digit code from your authenticator app, or one of your recovery codes.',
        'code' => 'Authentication code',
        'submit' => 'Verify',
        'back' => 'Back to sign in',
    ],
    'forgot' => [
        'title' => 'Reset your password',
        'subtitle' => 'Enter your email and we will send you a reset link.',
        'submit' => 'Send reset link',
        'back' => 'Back to sign in',
    ],
    'reset' => [
        'title' => 'Choose a new password',
        'password' => 'New password',
        'password_confirmation' => 'Confirm new password',
        'submit' => 'Reset password',
    ],
    'invitation' => [
        'title' => 'Join :company',
        'subtitle' => 'You have been invited to :company. Set up your access below.',
        'existing' => 'You already have an account (:email). Confirm with your current password to join this workspace.',
        'name' => 'Full name',
        'email' => 'Email',
        'password' => 'Choose a password',
        'password_confirmation' => 'Confirm password',
        'current_password' => 'Current password',
        'submit' => 'Accept invitation',
        'invalid_title' => 'Invitation unavailable',
        'invalid_body' => 'This invitation link is invalid, has already been used, or has expired. Ask your administrator to send a new one.',
    ],
    'password_hint' => 'At least 12 characters with upper- and lower-case letters, a number and a symbol.',
];
