<?php

namespace App\Models;

use App\Domain\Invoice\Enums\DocumentType;
use App\Infrastructure\Shared\File\Traits\HasFileUploads;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use CrudTrait, HasFactory, HasFileUploads, Sluggable;

    protected $fillable = [
        'name',
        'slug',
        'user_id',
        'price',
        'unit',
        'currency',
        'tax_id',
        'category_id',
        'description',
        'image',
        'archived_at',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'archived_at' => 'immutable_datetime',
    ];

    /**
     * Return the sluggable configuration array for this model.
     */
    public function sluggable(): array
    {
        return [
            'slug' => [
                'source' => 'name',
            ],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | RELATIONS
    |--------------------------------------------------------------------------
    */
    /**
     * The invoices with a line of this product, each once; corrective documents do not count
     *
     * @return BelongsToMany<IssuedDocument, $this>
     */
    public function invoices(): BelongsToMany
    {
        $relation = $this->belongsToMany(
            IssuedDocument::class,
            'issued_document_lines',
            'product_id',
            'document_id',
        );
        $relation->where('issued_documents.type', DocumentType::INVOICE->value);
        $relation->distinct();

        return $relation;
    }

    /**
     * Get the user who owns the product.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the tax applied to the product.
     *
     * @return BelongsTo<Tax, $this>
     */
    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class, 'tax_id');
    }

    /**
     * Get the category of the product.
     *
     * @return BelongsTo<ProductCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /**
     * Handle image upload, replacement and deletion
     */
    public function setImageAttribute(mixed $value): void
    {
        // Use standardized context-based handling (product_image)
        $this->handleFileUpload(
            'image',
            $value,
            'products/' . ($this->id ?? uniqid()),
            [
                'disk' => 'public',
                'sanitizeFilename' => true,
                'randomizeFilename' => false,
            ],
            'product_image',
        );
    }

    /**
     * Get URL to the image file
     */
    public function getFileUrl(string $attribute = 'image', ?int $index = null): ?string
    {
        return $this->getAttributeFileUrl($attribute, $index);
    }

    /**
     * Get a URL to the image thumbnail file
     */
    public function getImageThumbUrl(): ?string
    {
        if (!empty($this->image)) {
            $disk = Storage::disk('public');

            return $disk->path($this->image);
        }

        return null;
    }
}
