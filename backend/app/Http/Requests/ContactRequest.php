<?php

namespace App\Http\Requests;

use App\Models\Contact;
use App\Support\BusinessDate;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Used for both creating and updating a contact. Every member of the firm
 * (including paralegals) works with contacts, so authorization is just
 * "logged in"; the tenant scope keeps other firms' contacts out of reach.
 */
class ContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in([Contact::TYPE_PERSON, Contact::TYPE_ORGANIZATION])],
            'first_name' => ['nullable', 'string', 'max:255', 'required_if:type,person'],
            'last_name' => ['nullable', 'string', 'max:255', 'required_if:type,person'],
            'organization_name' => ['nullable', 'string', 'max:255', 'required_if:type,organization'],
            'aliases' => ['nullable', 'array', 'max:10'],
            'aliases.*' => ['nullable', 'string', 'max:255'], // blanks arrive as null (ConvertEmptyStringsToNull)
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'size:2', 'alpha'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before:'.BusinessDate::today()],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'first_name.required_if' => 'A person needs a first name.',
            'last_name.required_if' => 'A person needs a last name.',
            'organization_name.required_if' => 'An organization needs a name.',
        ];
    }

    /**
     * Validated data, cleaned up: names that don't apply to the chosen type are
     * cleared, blank aliases dropped, and the state uppercased.
     *
     * @return array<string, mixed>
     */
    public function contactData(): array
    {
        $data = $this->validated();
        $isPerson = $data['type'] === Contact::TYPE_PERSON;

        $data['first_name'] = $isPerson ? $data['first_name'] : null;
        $data['last_name'] = $isPerson ? $data['last_name'] : null;
        $data['organization_name'] = $isPerson ? null : $data['organization_name'];
        $data['aliases'] = array_values(array_filter(array_map(fn ($alias) => trim((string) $alias), $data['aliases'] ?? [])));
        $data['state'] = isset($data['state']) ? strtoupper($data['state']) : null;

        return $data;
    }
}
