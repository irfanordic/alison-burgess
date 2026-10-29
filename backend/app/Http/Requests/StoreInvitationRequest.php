<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\Invitation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-members');
    }

    /**
     * Owners may invite lawyers and paralegals. Making someone an owner is a
     * separate, deliberate action (least privilege).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(Role::class)->only([Role::Lawyer, Role::Paralegal])],
        ];
    }

    /**
     * Checks that need the database: not already a member, not already invited.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('email')) {
                    return;
                }

                $email = $this->normalizedEmail();
                $firm = $this->user()->currentFirm;

                if ($firm->users()->whereRaw('lower(email) = ?', [$email])->exists()) {
                    $validator->errors()->add('email', 'This person is already a member of your firm.');
                } elseif (Invitation::query()->pending()->where('email', $email)->exists()) {
                    $validator->errors()->add('email', 'This person already has a pending invitation.');
                }
            },
        ];
    }

    public function normalizedEmail(): string
    {
        return strtolower(trim((string) $this->input('email')));
    }
}
