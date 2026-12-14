<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domain\Party\DTO\ContactWriteData;
use App\Http\Requests\Party\ContactInput;
use App\Http\Requests\Party\PartyInput;
use App\Http\Requests\Party\PartyLogoInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A contact saved in the admin, for the user chosen as its owner on creation.
 */
final class ContactRequest extends FormRequest
{
    /**
     * @return array<string, list<string|object>>
     */
    public function rules(): array
    {
        $field = static fn (string $field): string => $field;
        $rules = PartyInput::rules($this->all(), $field) + PartyLogoInput::rules() + ContactInput::rules($field);

        if ($this->isMethod('POST')) {
            $rules['user_id'] = [
                'required',
                'integer',
                'exists:users,id',
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $field = static fn (string $field): string => $field;

        return PartyInput::attributes($field) + ContactInput::attributes($field) + [
            'user_id' => __('parties.fields.owner'),
            'logo' => __('parties.fields.logo'),
        ];
    }

    public function writeData(): ContactWriteData
    {
        $validated = $this->validated();

        return new ContactWriteData(
            PartyInput::profile($validated),
            PartyInput::text($validated, 'contact_person'),
            (bool) $validated['is_vat_payer'],
        );
    }
}
