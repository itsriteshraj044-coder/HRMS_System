<?php

return [
    'title' => 'Announcements',
    'none' => 'No announcements.',
    'new' => 'New announcement',
    'all_view' => 'All (including scheduled and expired)',
    'my_view' => 'For me',
    'fields' => [
        'title' => 'Title', 'body' => 'Message', 'audience' => 'Audience', 'departments' => 'Departments', 'branches' => 'Branches',
        'publish_at' => 'Publish at (empty = now)', 'expires_at' => 'Expires at', 'is_pinned' => 'Pin to top',
        'requires_acknowledgement' => 'Ask everyone to acknowledge', 'notify' => 'Notify the audience by email and in-app',
    ],
    'audiences' => ['all' => 'Everyone', 'departments' => 'Selected departments', 'branches' => 'Selected branches'],
    'pinned' => 'Pinned',
    'scheduled' => 'Scheduled',
    'expired' => 'Expired',
    'new_badge' => 'New',
    'by' => 'By :name',
    'acknowledge' => 'I acknowledge',
    'acknowledged_on' => 'Acknowledged :date',
    'stats' => ':reads read · :acks acknowledged · audience :audience',
    'published' => 'Announcement published.',
    'acknowledged' => 'Acknowledged.',
    'deleted' => 'Announcement deleted.',
    'delete' => 'Delete',
];
