<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The type-specific row of a corrective document (D-044, D-050 point 15).
 */
class CorrectiveDocument extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'document_id';

    protected $fillable = [
        'document_id',
        'invoice_id',
        'reason',
    ];

    /**
     * @return BelongsTo<IssuedDocument, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(IssuedDocument::class, 'invoice_id');
    }
}
