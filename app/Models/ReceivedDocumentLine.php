<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line of the breakdown of a received document by category (D-051, point 4).
 */
class ReceivedDocumentLine extends Model
{
    protected $fillable = [
        'document_id',
        'description',
        'category_id',
        'is_small_asset',
        'rate',
        'amount',
    ];

    protected function casts(): array
    {
        return [
            'is_small_asset' => 'boolean',
            'rate' => 'decimal:2',
            'amount' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<ReceivedDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(ReceivedDocument::class, 'document_id');
    }

    /**
     * @return BelongsTo<ReceivedDocumentCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ReceivedDocumentCategory::class, 'category_id');
    }
}
