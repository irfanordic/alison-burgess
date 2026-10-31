<?php

namespace App\Http\Requests;

use App\Models\Matter;
use App\Models\TimeEntry;
use App\Support\BillableTime;
use App\Support\BusinessDate;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Logging (POST) or correcting (PUT) a time entry.
 *
 * Anyone may log their own time. Only people who can see billing may set the
 * rate: for everyone else it comes from the matter's rate tier.
 */
class TimeEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $entry = $this->route('timeEntry');

        return ! $entry instanceof TimeEntry || $entry->isEditableBy($this->user());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'matter_id' => [$required, 'integer', Rule::exists('matters', 'id')->where('firm_id', $this->user()->current_firm_id)],
            'worked_on' => [$required, 'date_format:Y-m-d', 'before_or_equal:'.BusinessDate::today()],
            'minutes' => [$required, 'integer', 'min:1', 'max:'.BillableTime::MAX_MINUTES],
            'description' => [$required, 'string', 'max:1000'],
            'billable' => ['sometimes', 'boolean'],
            // Up to $100,000/h: a typo guard, not a business rule.
            'rate_cents' => [Rule::when(! $this->user()->can('view-billing'), ['missing']), 'sometimes', 'integer', 'min:0', 'max:10000000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'matter_id.exists' => 'Choose one of your firm’s matters.',
            'worked_on.before_or_equal' => 'Time can’t be logged for a day that hasn’t happened yet.',
            'minutes.min' => 'Enter how long you worked.',
            'minutes.max' => 'One entry can’t be longer than 24 hours.',
            'description.required' => 'Describe the work. It appears on the client’s bill.',
            'rate_cents.missing' => 'Only people who handle billing can change the rate.',
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->boolean('billable') && $validator->errors()->isEmpty() && ! $this->matter()->payer_type->allowsBillableTime()) {
                    $validator->errors()->add('billable', 'Time on a pro bono matter can’t be billed.');
                }
            },
        ];
    }

    /** The matter the entry will belong to: the one sent, or the entry's current one. */
    public function matter(): Matter
    {
        $entry = $this->route('timeEntry');

        return $this->has('matter_id')
            ? Matter::query()->findOrFail($this->integer('matter_id'))
            : $entry->matter;
    }
}
