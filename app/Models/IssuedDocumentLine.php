<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class IssuedDocumentLine extends Model
{
    use HasFactory;

    protected $fillable = [
        'document_id',
        'product_id',
        'name',
        'quantity',
        'price',
        'currency',
        'unit',
        'category',
        'description',
        'is_custom_product',
        'tax_rate',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'price' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'is_custom_product' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<IssuedDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(IssuedDocument::class, 'document_id');
    }

    /**
     * The line this difference line of a corrective document changes.
     *
     * @return HasOne<CorrectiveDocumentLine, $this>
     */
    public function correction(): HasOne
    {
        return $this->hasOne(CorrectiveDocumentLine::class, 'line_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
