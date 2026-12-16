<?php

return [
    'entity' => [
        'singular' => 'Expense',
        'plural' => 'Expenses',
    ],
    'titles' => [
        'index' => 'Expenses',
        'empty' => 'You have no expenses yet.',
        'delete' => 'Delete expense',
    ],
    'filters' => [
        'all_types' => 'All types',
        'reset' => 'Reset filter',
    ],
    'sections' => [
        'document' => 'Document',
    ],
    'actions' => [
        'back_to_list' => 'Back to the expense list',
        'download_attachment' => 'Attachment :number',
    ],
    'types' => [
        'received_invoice' => 'Received invoice',
        'receipt' => 'Receipt',
        'other_expense' => 'Other expense',
    ],
    'fields' => [
        'type' => 'Type',
        'user_id' => 'Owner',
        'supplier' => 'Supplier',
        'payee' => 'Payee',
        'customer' => 'Customer',
        'number' => 'Document number',
        'reference' => 'Reference',
        'date' => 'Date',
        'issue_date' => 'Issue date',
        'tax_point_date' => 'Tax point date',
        'expense_date' => 'Expense date',
        'received_date' => 'Date of receipt',
        'due_date' => 'Due date',
        'is_customer_vat_payer' => 'Customer is a VAT payer',
        'is_supplier_vat_payer' => 'Supplier is a VAT payer',
        'vat_lines' => 'VAT summary',
        'total' => 'Total',
        'currency' => 'Currency',
        'lines' => 'Breakdown by category',
        'note' => 'Note',
        'attachments' => 'Attachments',
    ],
    'lines' => [
        'fields' => [
            'description' => 'Description',
            'category' => 'Category',
            'small_asset' => 'Small asset',
            'rate' => 'VAT rate',
            'amount' => 'Base or amount',
        ],
    ],
    'vat_lines' => [
        'fields' => [
            'rate' => 'VAT rate',
            'base' => 'Base',
            'vat' => 'VAT',
        ],
    ],
    'messages' => [
        'limit_exceeded' => 'You have reached your plan\'s monthly limit of expenses (:limit).',
        'deleted' => 'The expense has been deleted.',
        'confirm_delete' => 'The expense will be deleted together with its attachments and cannot be restored. A VAT payer must keep tax documents of received supplies for 10 years from the end of the tax period in which the supply took place (section 35 of the Czech VAT Act).',
        'no_attachments' => 'The expense has no attachments.',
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
