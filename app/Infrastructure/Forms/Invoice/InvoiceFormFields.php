<?php

namespace App\Infrastructure\Forms\Invoice;

use App\Models\PaymentMethod;

trait InvoiceFormFields
{
    /**
     * Get invoice form field definitions; the parties come from the party picker. A draft gets its number and
     * dates at issue; the guest invoice is never issued, so its form has them.
     *
     * @param  array  $paymentMethods  Payment method options for dropdowns
     */
    protected function getInvoiceFields(array $paymentMethods = [], bool $guest = false): array
    {
        $fields = [
            // INVOICE data
            // we want to have Supplier logo at first place
            [
                'name' => 'invoice_logo',
                'label' => __('invoices.fields.invoice_logo'),
                'type' => 'file',
                'hint' => __('invoices.hints.invoice_logo'),
                'accept' => 'image/*',
            ],
            [
                'name' => 'template',
                'label' => __('invoices.fields.template'),
                'type' => 'hidden',
                'default' => 'default',
                'hint' => __('invoices.hints.template'),
            ],
            [
                'name' => 'number',
                'label' => __('invoices.fields.number_long'),
                'type' => 'text',
                'required' => true,
                'hint' => __('invoices.hints.number'),
                'guest' => true,
            ],
            [
                'name' => 'constant_symbol',
                'label' => __('invoices.fields.constant_symbol'),
                'type' => 'text',
                'hint' => __('invoices.hints.constant_symbol'),
            ],
            [
                'name' => 'specific_symbol',
                'label' => __('invoices.fields.specific_symbol'),
                'type' => 'text',
                'hint' => __('invoices.hints.specific_symbol'),
            ],
            [
                'name' => 'issue_date',
                'label' => __('invoices.fields.issue_date'),
                'type' => 'date',
                'hint' => __('invoices.hints.issue_date'),
                'required' => true,
                'guest' => true,
            ],
            [
                'name' => 'tax_point_date',
                'label' => __('invoices.fields.tax_point_date'),
                'type' => 'date',
                'hint' => __('invoices.hints.tax_point_date'),
                'required' => true,
                'guest' => true,
            ],
            [
                'name' => 'language',
                'label' => __('invoices.fields.language'),
                'type' => 'select_from_array',
                'hint' => __('invoices.hints.language'),
                'required' => true,
                'guest' => false,
            ],
            [
                'name' => 'payment_method_id',
                'label' => __('invoices.fields.payment_method'),
                'type' => 'select',
                'options' => $paymentMethods,
                'required' => true,
                'entity' => 'paymentMethod',
                'attribute' => 'name',
                'model' => PaymentMethod::class,
                'hint' => __('invoices.hints.payment_method'),
            ],
            [
                'name' => 'due_in',
                'label' => __('invoices.fields.due_in'),
                'type' => 'select_from_array',
                'options' => [
                    1 => '1 ' . __('invoices.units.days'),
                    3 => '3 ' . __('invoices.units.days'),
                    7 => '7 ' . __('invoices.units.days'),
                    14 => '14 ' . __('invoices.units.days'),
                    30 => '30 ' . __('invoices.units.days'),
                ],
                'hint' => __('invoices.hints.due_in'),
                'required' => true,
            ],
            [
                'name' => 'total',
                'label' => __('invoices.fields.amount'),
                'type' => 'number',
                'default' => 0,
                'hint' => __('invoices.hints.total'),
                'required' => true,
            ],
            [
                'name' => 'currency',
                'label' => __('invoices.fields.currency'),
                // The admin form sets the options; the frontend renders <x-currency-select>
                'type' => 'select_from_array',
                'hint' => __('invoices.hints.currency'),
                'placeholder' => __('invoices.placeholders.select_currency'),
                'required' => true,
            ],
            [
                'name' => 'note',
                'label' => __('invoices.fields.note'),
                'type' => 'textarea',
                'hint' => __('invoices.hints.note'),
            ],
        ];

        return array_values(
            array_filter(
                $fields,
                static fn (array $field): bool => ($field['guest'] ?? $guest) === $guest,
            ),
        );
    }
}
