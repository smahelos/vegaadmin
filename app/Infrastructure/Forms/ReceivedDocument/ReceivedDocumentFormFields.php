<?php

declare(strict_types=1);

namespace App\Infrastructure\Forms\ReceivedDocument;

use App\Domain\Shared\Money\Enums\Currency;
use App\Infrastructure\Forms\Party\AdminDocumentFormFields;
use App\Models\PaymentMethod;
use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentCategory;
use App\Models\Status;
use App\Models\Tax;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ReceivedDocumentFormFields
{
    /** @return array<string, string> */
    public static function supplierFilter(): array
    {
        return [
            'name' => 'contact_id',
            'type' => 'select2',
            'label' => __('received_documents.fields.supplier'),
        ];
    }

    /** @return array<string, string> */
    public static function categoryFilter(): array
    {
        return [
            'name' => 'category_id',
            'type' => 'select2',
            'label' => __('received_documents.fields.category_id'),
        ];
    }

    /**
     * Archived categories included: a filter finds stored received documents, which may hold a category no longer
     * offered. Every user has categories of the same names, so each label names the owner, also a soft-deleted one
     * whose documents stay listed.
     *
     * @return array<int, string> category label by id
     */
    public static function categoryNames(): array
    {
        $categoryQuery = ReceivedDocumentCategory::query();
        $categoryQuery->with(
            [
                'user' => static fn (BelongsTo $owner): BelongsTo => $owner->withTrashed(),
            ],
        );
        $categoryQuery->orderBy('name');
        $labels = [];
        foreach ($categoryQuery->get() as $category) {
            $labels[$category->id] = $category->name . ' (' . $category->user->name . ')';
        }

        return $labels;
    }

    /** @return array<string, string> */
    public static function statusFilter(): array
    {
        return [
            'name' => 'status_id',
            'type' => 'select2',
            'label' => __('received_documents.fields.status_id'),
        ];
    }

    /**
     * @param  array<string, string>  $countries
     * @param  array<string, string>  $currencies  currency labels by code
     * @return list<array<string, mixed>>
     */
    public static function fields(
        array $countries,
        array $currencies,
        ?ReceivedDocument $document,
    ): array {
        $fields = [];
        $half = ['class' => 'form-group col-12 col-md-6'];
        foreach (
            [
                'date' => 'datepicker',
                'reference_number' => 'text',
                'amount' => 'number',
                'tax_amount' => 'number',
                'description' => 'textarea',
            ] as $name => $type
        ) {
            $field = [
                'name' => $name,
                'label' => __('received_documents.fields.' . $name),
                'type' => $type,
                'wrapper' => $half,
            ];
            if ($type === 'number') {
                $field['attributes'] = ['step' => '0.01'];
            }
            $fields[] = $field;
        }
        $fields[] = [
            'name' => 'currency',
            'label' => __('received_documents.fields.currency'),
            'type' => 'select2_from_array',
            'options' => $currencies,
            'default' => Currency::CZK->value,
            'wrapper' => $half,
        ];
        // The owner's categories; a stored document also keeps its category when it is archived
        $categorySource = [];
        if ($document !== null) {
            $categorySource['kept'] = $document->category_id;
        }
        $fields[] = [
            'name' => 'category_id',
            'label' => __('received_documents.fields.category_id'),
            'type' => 'select2_from_ajax',
            'model' => ReceivedDocumentCategory::class,
            'attribute' => 'name',
            'entity' => false,
            'data_source' => route('admin.received-documents.categories', $categorySource),
            'dependencies' => ['user_id'],
            'allows_null' => false,
            'minimum_input_length' => 0,
            'wrapper' => $half,
        ];
        foreach (
            [
                'payment_method_id' => ['paymentMethod', PaymentMethod::class],
                'status_id' => ['status', Status::class],
            ] as $name => [$entity, $model]
        ) {
            $field = [
                'name' => $name,
                'label' => __('received_documents.fields.' . $name),
                'type' => 'select2',
                'entity' => $entity,
                'model' => $model,
                'attribute' => 'name',
                'wrapper' => $half,
            ];
            if ($name === 'status_id') {
                $field['options'] = function (Builder $query): Collection {
                    $query->whereHas(
                        'category',
                        fn (Builder $category) => $category->where('slug', 'expense-statuses'),
                    );
                    $query->where('is_active', true);

                    return $query->get();
                };
            }
            $fields[] = $field;
        }
        $fields[] = [
            'name' => 'attachments',
            'label' => __('received_documents.fields.attachments'),
            'type' => 'files_list',
            'upload' => true,
            'accept' => '.pdf,.jpg,.jpeg,.png',
            'disk' => 'documents',
            'download_route' => 'admin.received-documents.attachments.download',
            'hint' => __('received_documents.hints.attachments'),
        ];
        $query = Tax::where('slug', 'dph');
        $taxRates = $query->pluck('name', 'rate');
        $fields[] = [
            'name' => 'tax_rate',
            'label' => __('received_documents.fields.tax_rate'),
            'type' => 'select_from_array',
            'options' => $taxRates->all(),
            'wrapper' => $half,
        ];
        $fields[] = [
            'name' => 'tax_included',
            'label' => __('received_documents.fields.tax_included'),
            'type' => 'checkbox',
            'default' => true,
            'wrapper' => ['class' => 'form-group col-12 col-md-6 tax_included_parent'],
        ];

        $fields = array_column(
            $fields,
            null,
            'name',
        );
        $fields['description']['wrapper'] = ['class' => 'form-group col-12'];
        $parties = AdminDocumentFormFields::parties('supplier', $document);

        return [
            AdminDocumentFormFields::section(
                'selection',
                __('parties.sections.document_parties'),
            ),
            ...$parties,
            AdminDocumentFormFields::section(
                'document',
                __('received_documents.sections.document'),
            ),
            $fields['date'],
            $fields['reference_number'],
            $fields['payment_method_id'],
            AdminDocumentFormFields::section(
                'business',
                __('received_documents.fields.customer'),
            ),
            AdminDocumentFormFields::businessPreview('customer', $document),
            AdminDocumentFormFields::section(
                'counterparty',
                __('received_documents.fields.supplier'),
            ),
            ...AdminDocumentFormFields::counterparty('supplier', $countries),
            AdminDocumentFormFields::supplierLogo('contact', $document),
            AdminDocumentFormFields::section(
                'account',
                __('parties.sections.supplier_account'),
            ),
            [
                'name' => 'document_account_mode',
                'type' => 'document_account_mode',
            ],
            ...AdminDocumentFormFields::accountFields($countries, true),
            AdminDocumentFormFields::section(
                'amounts',
                __('received_documents.sections.amounts'),
            ),
            $fields['amount'],
            $fields['currency'],
            $fields['tax_rate'],
            $fields['tax_included'],
            $fields['tax_amount'],
            AdminDocumentFormFields::section(
                'status',
                __('received_documents.sections.status'),
            ),
            $fields['status_id'],
            $fields['category_id'],
            AdminDocumentFormFields::section(
                'other',
                __('received_documents.sections.other'),
            ),
            $fields['description'],
            $fields['attachments'],
        ];
    }
}
