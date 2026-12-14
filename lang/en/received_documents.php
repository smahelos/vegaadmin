<?php

return [
    'sections' => [
        'document' => 'Document details',
        'amounts' => 'Amounts, VAT and currency',
        'status' => 'Status and category',
        'other' => 'Other details and attachments',
    ],
    'entity' => [
        'singular' => 'Expense',
        'plural' => 'Expenses',
    ],
    'fields' => [
        'supplier' => 'Supplier',
        'customer' => 'Customer',
        'date' => 'Date',
        'amount' => 'Amount',
        'currency' => 'Currency',
        'category_id' => 'Category',
        'payment_method_id' => 'Payment Method',
        'reference_number' => 'Reference Number',
        'description' => 'Description',
        'receipt_file' => 'Receipt',
        'attachments' => 'Attachments',
        'tax_rate' => 'Tax Rate',
        'tax_included' => 'Tax is included in the amount',
        'tax_amount' => 'Tax Amount',
        'status_id' => 'Status',
        'user_id' => 'Owner',
    ],
    'hints' => [
        'reference_number' => 'E.g. invoice number, receipt number, etc.',
        'attachments' => 'Upload the document as you received it: PDF, JPG or PNG, up to 10 MB per file.',
        'tax_included' => 'Check if tax is already included in the total amount',
    ],
    'messages' => [
        'created' => 'Expense created.',
        'updated' => 'Expense updated.',
        'limit_exceeded' => 'You have reached your plan\'s monthly limit of expenses (:limit).',
    ],
    'filters' => [
        'date_range' => 'Date Range',
    ],
    'categories' => [
        'entity' => [
            'singular' => 'Expense category',
            'plural' => 'Expense categories',
        ],
        'titles' => [
            'index' => 'Expense categories',
            'remove' => 'Remove category',
        ],
        'filters' => [
            'active' => 'Active',
            'archived' => 'Archived',
        ],
        'fields' => [
            'name' => 'Name',
        ],
        'hints' => [
            'index' => 'Categories break your expenses down by what you paid for. A category that expenses already use is archived when removed, and those expenses keep it.',
        ],
        'placeholders' => [
            'name' => 'For example Training',
        ],
        'actions' => [
            'create' => 'Add category',
            'rename' => 'Rename',
            'remove' => 'Remove',
            'restore' => 'Restore',
        ],
        'messages' => [
            'created' => 'The category has been added.',
            'updated' => 'The category has been renamed.',
            'deleted' => 'The category has been deleted.',
            'archived' => 'Expenses use the category, so it has been archived. You can restore it under "Archived".',
            'restored' => 'The category has been restored.',
            'none' => 'You have no active category.',
            'none_archived' => 'You have no archived category.',
            'remove_confirm' => 'The category “:name” will be deleted. If expenses use it, it will be archived instead and those expenses keep it.',
        ],
        'validation' => [
            'name_taken' => 'You already have a category with this name.',
            'name_taken_archived' => 'An archived category has this name. Restore it under "Archived".',
            'archived' => 'An archived category cannot be selected. Restore it under expense categories.',
        ],
        // Created once for a new account and then the user's own text (PRD_RECEIVED_DOCUMENTS section 5)
        'defaults' => [
            'materials' => 'Materials and goods',
            'services' => 'Services',
            'rent_and_energy' => 'Rent and energy',
            'phone_and_internet' => 'Phone and internet',
            'software' => 'Software and subscriptions',
            'travel' => 'Travel and transport',
            'fuel' => 'Fuel',
            'marketing' => 'Marketing',
            'insurance' => 'Insurance',
            'fees' => 'Fees',
            'office_supplies' => 'Office supplies',
            'other' => 'Other',
        ],
    ],
];
