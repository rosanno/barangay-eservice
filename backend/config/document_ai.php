<?php

return [
    'key' => env('GEMINI_API_KEY'),
    'model' => env('DOCUMENT_AI_MODEL', 'gemini-3.8-flash'),

    // What each document type needs. Keys must match document_types.name.
    // Edit these to match your barangay's actual rules.
    'requirements' => [
        'default' => ['Valid ID showing name and address'],
        'Barangay Clearance' => ['Valid government ID', 'Proof of residency'],
        'Certificate of Indigency' => ['Valid ID', 'Proof of residency', 'Proof of income or situation'],
    ],
];