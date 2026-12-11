<?php

declare(strict_types=1);

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role;

class RoleLimit extends Model
{
    use CrudTrait;

    protected $fillable = [
        'role_id',
        'invoices',
        'received_documents',
        'businesses',
        'contacts',
        'products',
    ];

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    protected function casts(): array
    {
        return [
            'invoices' => 'integer',
            'received_documents' => 'integer',
            'businesses' => 'integer',
            'contacts' => 'integer',
            'products' => 'integer',
        ];
    }
}
