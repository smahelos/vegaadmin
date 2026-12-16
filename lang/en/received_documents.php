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
        'create' => 'New expense',
        'edit' => 'Edit expense',
    ],
    'filters' => [
        'all_types' => 'All types',
    ],
    'sections' => [
        'document' => 'Document',
    ],
    'hints' => [
        'tax_point_date' => 'An empty tax point date is filled with the issue date.',
        'receipt_total' => 'For a receipt, enter the total of each rate; the base and VAT are calculated. If the receipt states its base and VAT, overwrite them to match.',
        'lines' => 'While the expense has one line, the line takes the amount of the whole document. For several categories, split it into more lines; on a document with VAT, the line bases of each rate add up to the VAT summary.',
        'attachments' => 'PDF, JPG or PNG, up to 10 MB each.',
    ],
    'placeholders' => [
        'category' => 'Select a category',
    ],
    'actions' => [
        'back_to_list' => 'Back to the expense list',
        'download_attachment' => 'Attachment :number',
        'create' => 'New expense',
        'add_line' => 'Add line',
        'remove_line' => 'Remove line',
        'add_vat_line' => 'Add rate',
        'remove_vat_line' => 'Remove rate',
        'remove_attachment' => 'Remove',
        'upload_attachments' => 'Upload attachments',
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
            'total' => 'Total incl. VAT',
        ],
    ],
    'messages' => [
        'limit_exceeded' => 'You have reached your plan\'s monthly limit of expenses (:limit).',
        'deleted' => 'The expense has been deleted.',
        'confirm_delete' => 'The expense will be deleted together with its attachments and cannot be restored. A VAT payer must keep tax documents of received supplies for 10 years from the end of the tax period in which the supply took place (section 35 of the Czech VAT Act).',
        'no_attachments' => 'The expense has no attachments.',
        'created' => 'The expense has been saved.',
        'updated' => 'The expense has been updated.',
    ],
    'validation' => [
        'lines_do_not_match_total' => 'The line amounts do not add up to the document total.',
        'lines_do_not_match_vat_summary' => 'The line bases of each rate must add up to the base of that rate in the VAT summary, and every line must have a rate of the summary.',
        'receipt_above_limit' => 'A receipt (simplified tax document) may be for at most CZK 10,000. Enter a higher expense as a received invoice.',
        'duplicate' => 'You already have a document with this number from the same supplier.',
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
