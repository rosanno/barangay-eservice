<?php

/**
 * config/permissions.php — the single place that decides who can do what.
 * Change a role's access by editing its `permissions` list; no other code needs to change.
 * `grantable` permissions can also be given to an individual account ("if authorized").
 */
return [

    'permissions' => [
        // Resident portal — document requests, appointments and household info for the person's own use
        'resident.services' => ['label' => 'Use resident services', 'group' => 'Resident portal'],

        'dashboard.view' => ['label' => 'View dashboard', 'group' => 'General'],

        'residents.view' => ['label' => 'View residents', 'group' => 'Residents'],
        'residents.create' => ['label' => 'Register residents', 'group' => 'Residents'],
        'residents.update' => ['label' => 'Edit resident records', 'group' => 'Residents', 'grantable' => true],

        'households.view' => ['label' => 'View households', 'group' => 'Households'],
        'households.manage' => ['label' => 'Update household status', 'group' => 'Households'],
        'households.delete' => ['label' => 'Delete households', 'group' => 'Households'],
        'puroks.manage' => ['label' => 'Manage puroks', 'group' => 'Households'],

        'documents.view' => ['label' => 'View document requests', 'group' => 'Documents'],
        'documents.create' => ['label' => 'Create requests for residents', 'group' => 'Documents'],
        'documents.approve' => ['label' => 'Approve / process documents', 'group' => 'Documents', 'grantable' => true],

        'appointments.view' => ['label' => 'View appointments', 'group' => 'Appointments'],
        'appointments.manage' => ['label' => 'Manage appointments', 'group' => 'Appointments', 'grantable' => true],

        'reports.view' => ['label' => 'View reports & statistics', 'group' => 'Reports'],
        'reports.export' => ['label' => 'Export report data', 'group' => 'Reports', 'grantable' => true],

        'census.campaigns.manage' => ['label' => 'Manage census campaigns', 'group' => 'Census'],
        'census.surveys.collect' => ['label' => 'Conduct household surveys', 'group' => 'Census', 'grantable' => true],
        'census.surveys.verify' => ['label' => 'Verify household surveys', 'group' => 'Census'],

        // Payments, health and nutrition modules are not built yet; the permissions are ready for them.
        'payments.view' => ['label' => 'View payments', 'group' => 'Payments'],
        'payments.record' => ['label' => 'Record payments', 'group' => 'Payments', 'grantable' => true],
        'payments.manage' => ['label' => 'Manage payments', 'group' => 'Payments'],

        'health.view' => ['label' => 'View health records', 'group' => 'Health'],
        'health.manage' => ['label' => 'Manage health records & visits', 'group' => 'Health'],
        'nutrition.manage' => ['label' => 'Manage nutrition programs', 'group' => 'Health'],
        'maternal.manage' => ['label' => 'Manage maternal care records', 'group' => 'Health'],

        'users.manage' => ['label' => 'Manage user accounts', 'group' => 'System'],
        'settings.manage' => ['label' => 'Manage system settings', 'group' => 'System'],
    ],

    'roles' => [
        'admin' => [
            'label' => 'System Administrator',
            'group' => 'System',
            'description' => 'Full access to everything.',
            'permissions' => ['*'],
        ],

        // ── Barangay officials ──────────────────────────────────────
        'captain' => [
            'label' => 'Barangay Captain',
            'group' => 'Barangay officials',
            'description' => 'Oversees all barangay services; views residents; approves documents; manages accounts.',
            'permissions' => [
                'dashboard.view',
                'residents.view',
                'households.view',
                'documents.view',
                'documents.approve',
                'appointments.view',
                'appointments.manage',
                'reports.view',
                'reports.export',
                'census.campaigns.manage',
                'census.surveys.verify',
                'payments.view',
                'users.manage',
            ],
        ],
        'secretary' => [
            'label' => 'Barangay Secretary',
            'group' => 'Barangay officials',
            'description' => 'Runs day-to-day records: residents, documents, appointments and census.',
            'permissions' => [
                'dashboard.view',
                'residents.view',
                'residents.create',
                'residents.update',
                'households.view',
                'households.manage',
                'puroks.manage',
                'documents.view',
                'documents.create',
                'documents.approve',
                'appointments.view',
                'appointments.manage',
                'reports.view',
                'reports.export',
                'census.campaigns.manage',
                'census.surveys.collect',
                'census.surveys.verify',
                'payments.view',
                'payments.record',
            ],
        ],
        'treasurer' => [
            'label' => 'Barangay Treasurer',
            'group' => 'Barangay officials',
            'description' => 'Manages payments; sees reports and document requests but cannot approve documents.',
            'permissions' => [
                'dashboard.view',
                'documents.view',
                'reports.view',
                'payments.view',
                'payments.record',
                'payments.manage',
            ],
        ],
        'kagawad' => [
            'label' => 'Barangay Kagawad',
            'group' => 'Barangay officials',
            'description' => 'Limited resident access; can approve documents or manage appointments only when authorized.',
            'permissions' => [
                'dashboard.view',
                'residents.view',
                'residents.create',
                'households.view',
                'documents.view',
                'appointments.view',
                'reports.view',
            ],
        ],

        // ── Health workers ──────────────────────────────────────────
        'bhw' => [
            'label' => 'Barangay Health Worker (BHW)',
            'group' => 'Health workers',
            'description' => 'Household health visits, health monitoring and basic health records.',
            'permissions' => [
                'dashboard.view',
                'residents.view',
                'households.view',
                'census.surveys.collect',
                'health.view',
                'health.manage',
            ],
        ],
        'bns' => [
            'label' => 'Barangay Nutrition Scholar (BNS)',
            'group' => 'Health workers',
            'description' => 'Nutrition profiling, child growth monitoring and nutrition programs.',
            'permissions' => [
                'dashboard.view',
                'residents.view',
                'households.view',
                'census.surveys.collect',
                'health.view',
                'nutrition.manage',
            ],
        ],
        'bho' => [
            'label' => 'Barangay Health Officer',
            'group' => 'Health workers',
            'description' => 'Oversees barangay health activities and records.',
            'permissions' => [
                'dashboard.view',
                'residents.view',
                'households.view',
                'reports.view',
                'health.view',
                'health.manage',
                'nutrition.manage',
                'maternal.manage',
            ],
        ],
        'midwife' => [
            'label' => 'Midwife',
            'group' => 'Health workers',
            'description' => 'Maternal care, prenatal and postnatal monitoring.',
            'permissions' => [
                'dashboard.view',
                'residents.view',
                'households.view',
                'health.view',
                'maternal.manage',
            ],
        ],
        'nurse' => [
            'label' => 'Nurse',
            'group' => 'Health workers',
            'description' => 'Authorized health assessments and healthcare activities.',
            'permissions' => [
                'dashboard.view',
                'residents.view',
                'households.view',
                'health.view',
                'health.manage',
            ],
        ],

        // ── Existing generic roles ──────────────────────────────────
        'staff' => [
            'label' => 'Office Staff',
            'group' => 'Office',
            'description' => 'General office work: residents, documents, appointments and census collection.',
            'permissions' => [
                'dashboard.view',
                'residents.view',
                'residents.create',
                'residents.update',
                'households.view',
                'households.manage',
                'documents.view',
                'documents.create',
                'documents.approve',
                'appointments.view',
                'appointments.manage',
                'reports.view',
                'census.surveys.collect',
            ],
        ],

        // Resident = access to the resident portal. Combine it with any barangay role on ONE account
        // (e.g. a resident who is also the Secretary). `public` means "not a back-office role".
        'resident' => [
            'label' => 'Resident',
            'group' => 'Resident',
            'public' => true,
            'description' => 'Can use resident services: request documents, book appointments, view request status.',
            'permissions' => ['resident.services'],
        ],
    ],
];