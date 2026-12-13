<?php

return [
    'title' => 'Custom fields',
    'help' => 'Extra fields on employee records. They appear on the employee form and profile, in the report builder and as letter placeholders.',
    'section' => 'Additional information',
    'none' => 'No custom fields yet.',
    'new' => 'Add field',
    'types' => ['text' => 'Short text', 'textarea' => 'Long text', 'number' => 'Number', 'date' => 'Date', 'select' => 'Dropdown', 'checkbox' => 'Yes / no'],
    'fields' => [
        'label' => 'Label', 'key' => 'Key (optional; used as a letter placeholder)', 'type' => 'Type', 'options' => 'Options (one per line)',
        'help' => 'Help text', 'is_required' => 'Required', 'visible_to_employee' => 'Visible to the employee on their profile', 'is_active' => 'Active',
    ],
    'values' => ':count value(s) stored',
    'type_fixed' => 'The type cannot be changed after creation.',
    'up' => 'Move up',
    'down' => 'Move down',
    'saved' => 'Custom field saved.',
    'errors' => ['key_taken' => 'A field with this key already exists.'],
];
