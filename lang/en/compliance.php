<?php

return [
    'title' => 'Compliance calendar',
    'disclaimer' => 'This calendar tracks the obligations your company enters (filings, licences, audits, reviews). It does not know any law and does not make the company compliant — confirm requirements with your advisers.',
    'states' => ['overdue' => 'Overdue', 'due_soon' => 'Due soon', 'upcoming' => 'Upcoming', 'inactive' => 'Inactive / completed'],
    'categories' => ['statutory_filing' => 'Statutory filing', 'licence' => 'Licence / registration', 'audit' => 'Audit', 'policy_review' => 'Policy review', 'training' => 'Mandatory training', 'other' => 'Other'],
    'frequencies' => ['once' => 'One-off', 'monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'half_yearly' => 'Half-yearly', 'yearly' => 'Yearly'],
    'fields' => [
        'title' => 'Obligation', 'category' => 'Category', 'description' => 'Description', 'frequency' => 'Repeats', 'due_on' => 'Next due date',
        'remind_days_before' => 'Remind owner (days before)', 'owner' => 'Owner', 'active' => 'Active',
        'completed_on' => 'Completed on', 'note' => 'Note', 'evidence' => 'Evidence file (optional)',
    ],
    'new' => 'Add obligation',
    'none' => 'Nothing tracked yet.',
    'due' => 'Due :date',
    'owner_label' => 'Owner: :name',
    'complete' => 'Record completion',
    'history' => 'Completion history',
    'evidence' => 'Evidence',
    'policies' => 'Policy acknowledgements',
    'policies_help' => 'Company documents that require acknowledgement (current version).',
    'no_policies' => 'No documents require acknowledgement.',
    'ack_rate' => ':acks of :total acknowledged',
    'saved' => 'Saved.',
    'completed' => 'Completion recorded; recurring items roll forward to the next due date.',
    'inactive' => 'Completed / inactive',
];
