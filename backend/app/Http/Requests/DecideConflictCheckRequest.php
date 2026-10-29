<?php

namespace App\Http\Requests;

use App\Enums\ConflictDecision;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class DecideConflictCheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('decide-conflicts');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::enum(ConflictDecision::class)],
            // A conflict or a waiver must be explained (a waiver needs written informed consent).
            'note' => ['nullable', 'string', 'max:5000', 'required_unless:decision,clear'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'note.required_unless' => 'Explain the conflict, or how informed consent was obtained for a waiver.',
        ];
    }
}
