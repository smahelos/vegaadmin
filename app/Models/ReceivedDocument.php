<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\ReceivedDocument\Enums\ReceivedDocumentType;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReceivedDocument extends Model
{
    use CrudTrait;
    use HasFactory;

    protected $fillable = [
        'user_id',
        'type',
        'business_id',
        'contact_id',
        'bank_account_id',
        'number',
        'reference',
        'issue_date',
        'tax_point_date',
        'expense_date',
        'received_date',
        'due_date',
        'is_customer_vat_payer',
        'is_supplier_vat_payer',
        'total',
        'currency',
        'note',
        'attachments',
        'supplier_logo',
        'supplier_name',
        'supplier_company_number',
        'supplier_registration_country',
        'supplier_vat_number',
        'supplier_street',
        'supplier_city',
        'supplier_postal_code',
        'supplier_country',
        'supplier_email',
        'supplier_phone',
        'customer_name',
        'customer_company_number',
        'customer_registration_country',
        'customer_vat_number',
        'customer_street',
        'customer_city',
        'customer_postal_code',
        'customer_country',
        'customer_email',
        'customer_phone',
        'account_iban',
        'account_number',
        'account_bank_code',
        'account_country',
        'account_swift',
        'account_bank_name',
    ];

    protected function casts(): array
    {
        return [
            'type' => ReceivedDocumentType::class,
            'issue_date' => 'immutable_date',
            'tax_point_date' => 'immutable_date',
            'expense_date' => 'immutable_date',
            'received_date' => 'immutable_date',
            'due_date' => 'immutable_date',
            'is_customer_vat_payer' => 'boolean',
            'is_supplier_vat_payer' => 'boolean',
            'total' => 'decimal:2',
            'attachments' => 'array',
        ];
    }

    /**
     * The business whose purchase this document records.
     *
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * @return BelongsTo<BankAccount, $this>
     */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    /**
     * Get the user who recorded this received document.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<ReceivedDocumentLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(ReceivedDocumentLine::class, 'document_id');
    }

    /**
     * @return HasMany<ReceivedVatLine, $this>
     */
    public function vatLines(): HasMany
    {
        return $this->hasMany(ReceivedVatLine::class, 'document_id');
    }
}
