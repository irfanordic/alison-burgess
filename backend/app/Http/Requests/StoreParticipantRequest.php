<?php

namespace App\Http\Requests;

use App\Enums\ParticipantRole;
use App\Models\Matter;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreParticipantRequest extends FormRequest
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
            // Only this firm's contacts (an archived one is fine: e.g. a decedent).
            'contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')->where('firm_id', $this->user()->current_firm_id)],
            'role' => ['required', Rule::enum(ParticipantRole::class)],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['contact_id.exists' => 'Choose someone from your contacts.'];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var Matter $matter */
                $matter = $this->route('matter');

                $exists = $matter->participants()
                    ->where('contact_id', $this->integer('contact_id'))
                    ->where('role', $this->input('role'))
                    ->exists();

                if ($exists) {
                    $validator->errors()->add('role', 'This person already has that role in this matter.');
                }
            },
        ];
    }
}
