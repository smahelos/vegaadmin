<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ReceivedDocumentCategoryOptionResource extends JsonResource
{
    public function __construct(private readonly ReceivedDocumentCategoryDTO $category)
    {
        parent::__construct($category);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->category->id->value,
            'name' => $this->category->name,
        ];
    }
}
