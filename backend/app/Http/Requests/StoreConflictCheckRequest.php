<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Anyone in the firm may run a conflict check (paralegals often prepare them);
 * only lawyers and owners may decide one.
 */
class StoreConflictCheckRequest extends FormRequest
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
            'subject' => ['nullable', 'string', 'max:255'],
            'parties' => ['required', 'array', 'min:1', 'max:20'],
            'parties.*.name' => ['required', 'string', 'min:2', 'max:255'],
            'parties.*.email' => ['nullable', 'string', 'email', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'parties.required' => 'Add at least one person or organization to search for.',
            'parties.*.name.required' => 'Each party needs a name.',
        ];
    }

    /**
     * @return list<array{name: string, email: string|null}>
     */
    public function parties(): array
    {
        return array_map(fn (array $party) => [
            'name' => trim($party['name']),
            'email' => isset($party['email']) ? strtolower(trim($party['email'])) : null,
        ], $this->validated('parties'));
    }
}
