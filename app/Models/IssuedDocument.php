<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Invoice\Enums\DocumentType;
use App\Domain\Invoice\Enums\InvoiceStatus;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An issued document of any type (D-044): the type picks its Domain class.
 */
class IssuedDocument extends Model
{
    use CrudTrait;
    use HasFactory;

    /*
    |--------------------------------------------------------------------------
    | GLOBAL VARIABLES
    |--------------------------------------------------------------------------
    */
    protected $table = 'issued_documents';

    protected $guarded = ['id'];

    protected $casts = [
        'issue_date' => 'datetime:Y-m-d',
        'tax_point_date' => 'datetime:Y-m-d',
        'due_in' => 'integer',
        'type' => DocumentType::class,
        'total' => 'decimal:2',
        'payment_status' => InvoiceStatus::class,
        'issued_at' => 'immutable_datetime',
        'is_vat_payer' => 'boolean',
        'is_qr_payment' => 'boolean',
    ];

    /*
    |--------------------------------------------------------------------------
    | RELATIONS
    |--------------------------------------------------------------------------
    */
    /**
     * Get the payment method associated with the document
     *
     * @return BelongsTo<PaymentMethod, $this>
     */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    /**
     * @return HasMany<IssuedDocumentLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(IssuedDocumentLine::class, 'document_id');
    }

    /**
     * The type-specific row of a corrective document.
     *
     * @return HasOne<CorrectiveDocument, $this>
     */
    public function correctiveDocument(): HasOne
    {
        return $this->hasOne(CorrectiveDocument::class, 'document_id');
    }

    /**
     * The corrective documents of an invoice.
     *
     * @return HasMany<CorrectiveDocument, $this>
     */
    public function corrections(): HasMany
    {
        return $this->hasMany(CorrectiveDocument::class, 'invoice_id');
    }

    /**
     * @return HasMany<VatLine, $this>
     */
    public function vatLines(): HasMany
    {
        return $this->hasMany(VatLine::class, 'document_id');
    }

    /**
     * Get the user that owns the document
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /*
    |--------------------------------------------------------------------------
    | SCOPES
    |--------------------------------------------------------------------------
    */

    /*
    |--------------------------------------------------------------------------
    | ACCESSORS
    |--------------------------------------------------------------------------
    */
}
