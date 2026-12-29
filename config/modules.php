<?php

/*
|--------------------------------------------------------------------------
| Module Classification
|--------------------------------------------------------------------------
|
| This file classifies permissions (from config/permissions.php) into
| logical modules, and maps those modules to system/project types.
|
| Two formats are supported inside 'permissions':
|
|   'group_key'          — all actions of that group   (e.g. 'sale', 'product')
|   'group_key.action'   — one specific action         (e.g. 'report.sale item')
|
| Report permissions stay untouched in permissions.php ('report' group).
| Here they are split individually per report module using the
| 'report.{action}' dot-notation so each report can be toggled separately.
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | System Types
    |--------------------------------------------------------------------------
    | Maps each system/project type to the module keys it includes.
    */
    'systems' => [

        'Tailor Module' => [
            'core',
            'product_management',
            'inventory_management',
            'sales',
            'simple_purchase_management',
            'tailoring',
            'accounting',
            'hr_management',
            'employee_commission',
            'reports_sales',
            'reports_accounting',
            'reports_hr',
            'reports_tailoring',
        ],

        'Property Management Module' => [
            'core',
            'property_management',
            'product_management',
            'inventory_management',
            'advanced_purchase_management',
            'rent_out',
            'property appointment',
            'property service request',
            'lease',
            'maintenance',
            'accounting',
            'hr_management',
            'reports_accounting',
            'email_templates',
        ],

        'POS Module' => [
            'core',
            'mobile_app',
            'product_management',
            'inventory_management',
            'appointment',
            'sales',
            'reports_sales',
            'simple_purchase_management',
            'reports_hr',
            'accounting',
            'hr_management',
            'employee_commission',
            'kitchen_production',
            'reports_inventory',
            'reports_purchase',
            'reports_accounting',
            'reports_saloon',
        ],

        'School Module' => [
            'core',
            'mobile_app',
            'product_management',
            'inventory_management',
            'kitchen_production',
            'sales',
            'reports_sales',
            'simple_purchase_management',
            'school',
            'accounting',
            'hr_management',
            'employee_commission',
            'reports_hr',
            'reports_inventory',
            'reports_purchase',
            'reports_accounting',
            'email_templates',
        ],

        'Issues Module' => [
            'core',
            'product_management',
            'inventory_management',
            'support',
            'accounting',
            'hr_management',
            'employee_commission',
            'reports_support',
            'reports_accounting',
        ],

        'Agreement Module' => [
            'core',
            'agreement',
            'accounting',
            'hr_management',
            'reports_accounting',
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Login Screen Copy
    |--------------------------------------------------------------------------
    | What the sign-in screen says for each system type (keys match 'systems').
    | 'default' is used when no system is chosen, and fills any key a system
    | leaves out. 'features' are the three chips on the Split Horizon panel:
    | 'icon' is a Font Awesome 4.3 name, or 'live' for the pulsing dot.
    */
    'login' => [

        'default' => [
            'headline' => 'Run your whole business from',
            'highlight' => 'one calm place.',
            'lede' => 'Sales, inventory, accounts and your team — in sync across every branch.',
            'tagline' => 'Good to see you again.',
            'features' => [
                ['icon' => 'live', 'title' => 'Live', 'caption' => 'Real-time sync'],
                ['icon' => 'fa-shield', 'title' => 'Secure', 'caption' => 'Encrypted sessions'],
                ['icon' => 'fa-sitemap', 'title' => 'Multi', 'caption' => 'Branch ready'],
            ],
        ],

        'Tailor Module' => [
            'headline' => 'Tailor every order from',
            'highlight' => 'measure to delivery.',
            'lede' => 'Measurements, orders, tailors and payments — tracked from the first fitting to the final hand-over.',
            'tagline' => 'Your tailoring desk is ready.',
            'features' => [
                ['icon' => 'fa-scissors', 'title' => 'Measure', 'caption' => 'Saved per customer'],
                ['icon' => 'fa-tasks', 'title' => 'Orders', 'caption' => 'Every stage tracked'],
                ['icon' => 'fa-users', 'title' => 'Tailors', 'caption' => 'Work & commission'],
            ],
        ],

        'Property Management Module' => [
            'headline' => 'Manage every property from',
            'highlight' => 'one calm place.',
            'lede' => 'Leases, rent, bookings, maintenance and owners — collected and reconciled for you.',
            'tagline' => 'Your portfolio is waiting.',
            'features' => [
                ['icon' => 'fa-file-text-o', 'title' => 'Leases', 'caption' => 'Rent & renewals'],
                ['icon' => 'fa-calendar', 'title' => 'Bookings', 'caption' => 'Appointments'],
                ['icon' => 'fa-wrench', 'title' => 'Upkeep', 'caption' => 'Maintenance & snags'],
            ],
        ],

        'POS Module' => [
            'headline' => 'Sell faster at',
            'highlight' => 'every counter.',
            'lede' => 'Sales, stock, purchases and day closing — in sync across every branch and till.',
            'tagline' => 'Your counters are ready.',
            'features' => [
                ['icon' => 'live', 'title' => 'Live', 'caption' => 'Real-time stock'],
                ['icon' => 'fa-sitemap', 'title' => 'Multi', 'caption' => 'Branch ready'],
                ['icon' => 'fa-line-chart', 'title' => 'Reports', 'caption' => 'Daily insight'],
            ],
        ],

        'School Module' => [
            'headline' => 'Run your school\'s',
            'highlight' => 'cards & canteen.',
            'lede' => 'Student wallets, canteen sales, top-ups and parents — connected in one place.',
            'tagline' => 'Your campus is ready.',
            'features' => [
                ['icon' => 'fa-credit-card', 'title' => 'Wallets', 'caption' => 'Student cards'],
                ['icon' => 'fa-cutlery', 'title' => 'Canteen', 'caption' => 'Menus & pre-orders'],
                ['icon' => 'fa-users', 'title' => 'Parents', 'caption' => 'Portal & top-ups'],
            ],
        ],

        'Agreement Module' => [
            'headline' => 'Keep every contract',
            'highlight' => 'on terms and on time.',
            'lede' => 'Vendor contracts, payment terms, security and approvals — paid and tracked in one place.',
            'tagline' => 'Your contracts are ready.',
            'features' => [
                ['icon' => 'fa-file-text-o', 'title' => 'Contracts', 'caption' => 'Terms & extensions'],
                ['icon' => 'fa-shield', 'title' => 'Security', 'caption' => 'Bonds & deposits'],
                ['icon' => 'fa-gavel', 'title' => 'Approvals', 'caption' => 'Level by level'],
            ],
        ],

        'Issues Module' => [
            'headline' => 'Resolve every issue from',
            'highlight' => 'report to resolution.',
            'lede' => 'Issues, stock movements and your support team — tracked and aged in one place.',
            'tagline' => 'Your support desk is ready.',
            'features' => [
                ['icon' => 'fa-life-ring', 'title' => 'Issues', 'caption' => 'Track & assign'],
                ['icon' => 'fa-clock-o', 'title' => 'Aging', 'caption' => 'Nothing slips'],
                ['icon' => 'live', 'title' => 'Live', 'caption' => 'Real-time sync'],
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Module Definitions
    |--------------------------------------------------------------------------
    |
    | 'permissions' accepts two formats:
    |   'group_key'         → include all actions for that group
    |   'group_key.action'  → include one specific permission
    |
    | Report modules use the second format so each report is individually
    | selectable without touching config/permissions.php.
    |
    */
    'modules' => [

        // ── Core ──────────────────────────────────────────────────────────────
        'core' => [
            'label' => 'System Administration',
            'permissions' => [
                'dashboard',
                'user',
                'role',
                'branch',
                'country',
                'configuration',
                'backup',
                'system health',
                'visitor analytics',
                'api_log',
                'whatsapp',
                'log',
                'ticket',
                'report.day book',
                'report.day book export',
            ],
        ],

        // ── Product ───────────────────────────────────────────────────────────
        'product_management' => [
            'label' => 'Product Management',
            'permissions' => [
                'product',
                'asset',
                'category',
                'brand',
                'unit',
                'rack',
                'service',
                'combo offer',
                'product offer',
                'option group',
            ],
        ],

        // ── Inventory ─────────────────────────────────────────────────────────
        'inventory_management' => [
            'label' => 'Inventory Management',
            'permissions' => [
                'inventory',
                'inventory transfer',
            ],
        ],

        // ── Mobile App (APK download page + install steps) ────────────────────
        'mobile_app' => [
            'label' => 'Mobile App',
            'permissions' => [
                'mobile app',
            ],
        ],

        // ── Kitchen Production (restaurant daily batches → stock) ─────────────
        'kitchen_production' => [
            'label' => 'Kitchen Production',
            'permissions' => [
                'kitchen production',
            ],
        ],

        // ── Sales / POS ───────────────────────────────────────────────────────
        'sales' => [
            'label' => 'Sales & POS',
            'permissions' => [
                'customer',
                'customer kyc',
                'customer type',
                'sale',
                'coupon',
                'sales return',
                'day session',
                'day close',
            ],
        ],

        // ── Purchase ──────────────────────────────────────────────────────────
        'simple_purchase_management' => [
            'label' => 'Purchase Management',
            'permissions' => [
                'vendor',
                'purchase',
                'purchase return',
            ],
        ],

        // ── Purchase ──────────────────────────────────────────────────────────
        'advanced_purchase_management' => [
            'label' => 'Purchase Management',
            'permissions' => [
                'vendor',
                'purchase request',
                'local purchase order',
                'grn',
                'lpo-purchase',
            ],
        ],

        // ── Accounting ────────────────────────────────────────────────────────
        'accounting' => [
            'label' => 'Accounting',
            'permissions' => [
                'account',
                'account category',
                'account note',
                'expense',
                'income',
                'general voucher',
                'cheque',
            ],
        ],

        // ── School ────────────────────────────────────────────────────────────
        'school' => [
            'label' => 'School (Student Cards & Parent Portal)',
            'permissions' => [
                'student',
                'student card',
                'student topup',
                'student guardian',
                'student registration',
                'student settings',
                'student menu',
                // Reports are declared one by one (dot notation), like every other
                // report module — without this the role screen filters them out.
                'report.student wallet',
                'report.student recharge',
            ],
        ],

        // ── Agreement ─────────────────────────────────────────────────────────
        // Project contracts with vendors: terms, payments, security, approvals.
        // Opt-in (see ModuleAccess::OPT_IN): only tenants running a system that
        // lists it see the sidebar entry and the routes.
        'agreement' => [
            'label' => 'Agreements (Project Contracts)',
            'permissions' => [
                'project contract',
                'vendor',
            ],
        ],

        // ── Email Templates ───────────────────────────────────────────────────
        // Shared by every system that sends templated mail (appointments, parent invites).
        'email_templates' => [
            'label' => 'Email Templates',
            'permissions' => [
                'email template',
            ],
        ],

        // ── Email Templates ───────────────────────────────────────────────────
        // Shared by every system that sends templated mail (appointments, parent invites).
        'appointment' => [
            'label' => 'Appointments',
            'permissions' => [
                'appointment',
                'employee duty roster',
                'employee service staff',
            ],
        ],

        // ── HR ────────────────────────────────────────────────────────────────
        'hr_management' => [
            'label' => 'HR Management',
            'permissions' => [
                'employee',
                'employee attendance',
                'designation',
                'department',
            ],
        ],

        'employee_commission' => [
            'label' => 'Employee Commission',
            'permissions' => [
                'employee commission',
            ],
        ],

        // ── Saloon ────────────────────────────────────────────────────────────
        'saloon' => [
            'label' => 'Saloon',
            'permissions' => [
                'package category',
                'package',
            ],
        ],

        // ── Tailoring ─────────────────────────────────────────────────────────
        'tailoring' => [
            'label' => 'Tailoring',
            'permissions' => [
                'tailoring category',
                'tailoring measurement option',
                'tailoring order',
                'tailoring job completion',
            ],
        ],

        // ── Property Management ───────────────────────────────────────────────
        'property_management' => [
            'label' => 'Property Management',
            'permissions' => [
                'customer',
                'customer kyc',
                'asset',
                'property',
                'property dashboard',
                'property group',
                'property building',
                'property type',
                'property appointment',
                'property service request',
                'utility',
                'document type',
                'complaint category',
                'complaint',
                'tenant detail',
                'property lead',
                'api client',
            ],
        ],

        // ── Rent_out ───────────────────────────────────────────────────────────
        'rent_out' => [
            'label' => 'Rent_out',
            'permissions' => [
                'rent out',
                'rent out booking',
                'rent out security',
                'rent out cheque',
                'rent out utility',
                'rent out service',
                'rent out roi',
                'rent out commission',
                'rent out payment term',
                'rent out note',
                'rent out document',
                'rent out checklist',
                'rent out checklist item',
            ],
        ],

        // ── Sale ──────────────────────────────────────────────────────
        'lease' => [
            'label' => 'Sale',
            'permissions' => [
                'rent out lease',
                'rent out lease booking',
                'rent out lease cheque',
            ],
        ],

        // ── Maintenance ───────────────────────────────────────────────────────
        'maintenance' => [
            'label' => 'Maintenance',
            'permissions' => [
                'maintenance',
                'supply request',
            ],
        ],

        // ── Support & Issues ──────────────────────────────────────────────────
        'support' => [
            'label' => 'Support & Issues',
            'permissions' => [
                'issue',
            ],
        ],

        // ── Reports ───────────────────────────────────────────────────────────
        // Each report action from the 'report' group is listed individually
        // using 'report.{action}' so they can be toggled per module.
        // config/permissions.php is NOT changed — the 'report' group stays intact.

        'reports_sales' => [
            'label' => 'Reports - Sales',
            'permissions' => [
                'report.sale item',
                'report.sale category',
                'report.daily sale',
                'report.sale return item',
                'report.daily sales insights',
                'report.sales overview',
                'report.sale calendar',
                'report.sale and sales return items',
                'report.day wise sale',
                'report.monthly sale',
                'report.moq day close sync',
            ],
        ],

        'reports_purchase' => [
            'label' => 'Reports - Purchase',
            'permissions' => [
                'report.purchase item',
                'report.vendor aging',
            ],
        ],

        'reports_accounting' => [
            'label' => 'Reports - Accounting',
            'permissions' => [
                'report.income vs expense dashboard pie chart',
                'report.income vs expense dashboard bar chart',
                'report.profit loss',
                'report.profit loss statement',
                'report.trial balance',
                'report.balance sheet',
                'report.bank reconciliation report',
                'report.customer aging',
                'report.tax report',
                'report.day wise tax report',
            ],
        ],

        'reports_saloon' => [
            'label' => 'Reports - Saloon',
            'permissions' => [
                'report.customer',
            ],
        ],

        'reports_inventory' => [
            'label' => 'Reports - Inventory',
            'permissions' => [
                'report.stock analysis',
                'report.product',
            ],
        ],

        'reports_hr' => [
            'label' => 'Reports - HR',
            'permissions' => [
                'report.employee',
                'report.sale feedback',
                'report.employee productivity',
            ],
        ],

        'reports_crm' => [
            'label' => 'Reports - Customer',
            'permissions' => [
                'report.customer',
                'report.customer callback reminder',
            ],
        ],

        'reports_support' => [
            'label' => 'Reports - Support',
            'permissions' => [
                'report.issue item',
                'report.issue aging',
            ],
        ],

        'reports_tailoring' => [
            'label' => 'Reports - Tailoring',
            'permissions' => [
                'report.tailoring order item',
                'report.tailoring non delivery',
                'report.tailoring order item tailor',
            ],
        ],

    ],

];
