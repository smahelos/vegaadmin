<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

final class ReceivedDocumentCategoryRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, string>
     */
    public function rules(): array
    {
        // Determine current ID (if updating) using route parameter; fall back to NULL for create.
        $id = $this->route('id');
        if (!$id && $this->has('id')) {
            $id = $this->get('id');
        }
        $id = $id ?: 'NULL';

        return [
            'name' => 'required|string|min:2|max:255',
            'slug' => 'required|string|min:2|max:255|unique:received_document_categories,slug,' . $id,
            'color' => 'nullable|string|max:50',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('received_documents.categories.fields.name'),
            'slug' => __('received_documents.categories.fields.slug'),
            'color' => __('received_documents.categories.fields.color'),
            'description' => __('received_documents.categories.fields.description'),
            'is_active' => __('received_documents.categories.fields.is_active'),
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Generate slug if not provided
        if (empty($this->slug)) {
            $this->merge(
                [
                    'slug' => Str::slug($this->name),
                ],
            );
        }
    }
}
