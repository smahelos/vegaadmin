<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The line a difference line of a corrective document changes (D-050, point 15).
 */
class CorrectiveDocumentLine extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'line_id';

    protected $fillable = [
        'line_id',
        'document_id',
        'corrected_line_id',
    ];
}
