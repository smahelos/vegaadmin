<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The base and VAT of one rate of a received document as the document states them (D-051, point 7).
 */
class ReceivedVatLine extends Model
{
    protected $fillable = [
        'document_id',
        'rate',
        'base',
        'vat',
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:2',
            'base' => 'decimal:2',
            'vat' => 'decimal:2',
        ];
    }
}
