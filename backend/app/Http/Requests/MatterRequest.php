<?php

namespace App\Http\Requests;

use App\Enums\ConflictDecision;
use App\Enums\PayerType;
use App\Enums\PracticeArea;
use App\Models\ConflictCheck;
use App\Support\BusinessDate;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Opening (POST) or editing (PUT) a matter. Every member of the firm may do both.
 *
 * Any ID that arrives in the request (client, responsible lawyer, conflict
 * check) is checked against the *current firm*. Without that, someone could
 * attach another firm's contact by guessing its ID (an "IDOR" bug).
 */
class MatterRequest extends FormRequest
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
        $firmId = $this->user()->current_firm_id;
        $opening = $this->isMethod('post');

        return [
            'title' => ['required', 'string', 'max:255'],
            'practice_area' => ['required', Rule::enum(PracticeArea::class)],
            'payer_type' => ['required', Rule::enum(PayerType::class)],
            // Billing information: only people who can see billing may send it at all
            // ("missing", not "prohibited": prohibited still lets an empty value clear the tier).
            // An archived tier can stay on a matter that already has it, but can't be newly picked.
            'rate_tier_id' => [
                Rule::when(! $this->user()->can('view-billing'), ['missing']), 'nullable', 'integer',
                Rule::exists('rate_tiers', 'id')->where('firm_id', $firmId)->where(fn ($query) => $query
                    ->whereNull('archived_at')
                    ->orWhere('id', $this->route('matter')?->rate_tier_id)),
            ],
            // The agreed flat fee, in cents. Billing information, like the tier.
            'flat_fee_cents' => [Rule::when(! $this->user()->can('view-billing'), ['missing']), 'nullable', 'integer', 'min:0', 'max:100000000'],
            'responsible_user_id' => [
                'nullable', 'integer',
                Rule::exists('memberships', 'user_id')->where('firm_id', $firmId),
            ],
            'docket_number' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:5000'],
            'opened_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.BusinessDate::today()],
            'client_contact_id' => [
                Rule::requiredIf($opening), 'integer', // ignored on edit: clients are managed as participants
                Rule::exists('contacts', 'id')->where('firm_id', $firmId)->whereNull('archived_at'),
            ],
            'conflict_check_id' => [
                'nullable', 'integer',
                Rule::exists('conflict_checks', 'id')->where('firm_id', $firmId),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'client_contact_id.required' => 'Choose the client for this matter.',
            'client_contact_id.exists' => 'Choose a client from your contacts.',
            'responsible_user_id.exists' => 'The responsible person must be a member of your firm.',
            'rate_tier_id.exists' => 'Choose one of your firm’s rate tiers.',
            'rate_tier_id.missing' => 'Only people who handle billing can set the rate tier.',
            'flat_fee_cents.missing' => 'Only people who handle billing can set the flat fee.',
        ];
    }

    /**
     * A linked conflict check must have been cleared (or waived with consent).
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $checkId = $this->input('conflict_check_id');

                if ($checkId === null || $validator->errors()->has('conflict_check_id')) {
                    return;
                }

                // The model casts `decision` to the enum, so compare enum to enum (not to strings).
                $decision = ConflictCheck::query()->find($checkId)?->decision;

                if (! in_array($decision, [ConflictDecision::Clear, ConflictDecision::Waived], true)) {
                    $validator->errors()->add('conflict_check_id', 'Only a conflict check decided as clear or waived can be linked.');
                }
            },
        ];
    }

    /** @return array<string, mixed> */
    public function matterData(): array
    {
        return collect($this->validated())->except('client_contact_id')->all();
    }
}
