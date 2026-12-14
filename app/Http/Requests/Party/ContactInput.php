<?php

declare(strict_types=1);

namespace App\Http\Requests\Party;

use Closure;

/**
 * The fields only a contact has, for the Livewire form and the admin request. Field names are the snake_case request
 * keys; $key turns a field name into the key the caller validates.
 */
final class ContactInput
{
    /**
     * @param  Closure(string): string  $key
     * @return array<string, list<string>>
     */
    public static function rules(Closure $key): array
    {
        return [
            $key('contact_person') => [
                'nullable',
                'string',
                'max:255',
            ],
            $key('is_vat_payer') => [
                'required',
                'boolean',
            ],
        ];
    }

    /**
     * @param  Closure(string): string  $key
     * @return array<string, string>
     */
    public static function attributes(Closure $key): array
    {
        return [
            $key('contact_person') => __('contacts.fields.contact_person'),
            $key('is_vat_payer') => __('contacts.fields.is_vat_payer'),
        ];
    }
}
