<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\User\ValueObjects\UserId;
use Illuminate\Foundation\Http\FormRequest;

final class ReceivedDocumentCategorySelectionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user_id' => 'required|integer|min:1',
            'q' => 'nullable|string|max:255',
            'kept' => 'nullable|integer|min:1',
        ];
    }

    public function owner(): UserId
    {
        return UserId::fromInt(
            (int) $this->validated('user_id'),
        );
    }

    public function term(): ?string
    {
        $term = $this->validated('q');

        return $term === null ? null : (string) $term;
    }

    public function kept(): ?ReceivedDocumentCategoryId
    {
        $kept = $this->validated('kept');

        return $kept === null ? null : ReceivedDocumentCategoryId::fromInt((int) $kept);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'user_id' => __('parties.fields.owner'),
        ];
    }
}
