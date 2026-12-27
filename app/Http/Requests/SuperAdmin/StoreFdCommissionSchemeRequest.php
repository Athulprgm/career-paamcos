<?php

namespace App\Http\Requests\SuperAdmin;

use App\Enums\PaymentFrequency;
use App\Models\DepositScheme;
use App\Services\FdCommissionSchemeService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

class StoreFdCommissionSchemeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return auth()->check() && auth()->user()->isSuperAdmin();
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if ($this->deposit_scheme_id === 'NEW' || ! is_numeric($this->deposit_scheme_id)) {
            $this->merge(['deposit_scheme_id' => null]);
        } else {
            $scheme = DepositScheme::find((int) $this->deposit_scheme_id);
            $isExplicitClone = $this->filled('clone_from')
                || $this->input('mode') === 'clone'
                || $this->boolean('is_clone');

            if ($scheme && ! $isExplicitClone) {
                $isCreatingNewVariant = $this->input('action_mode') === 'create_new'
                    && $this->filled('name')
                    && trim((string) $this->input('name')) !== trim((string) $scheme->name);

                if ($isCreatingNewVariant) {
                    $this->merge([
                        'deposit_scheme_id' => null,
                        'action_mode' => 'create_new',
                    ]);
                } else {
                    $this->merge([
                        'deposit_scheme_id' => $scheme->id,
                        'action_mode' => 'update_existing',
                    ]);
                }
            } elseif ($isExplicitClone) {
                $this->merge([
                    'deposit_scheme_id' => null,
                    'action_mode' => 'create_new',
                ]);
            }
        }

        if ($this->filled('scheme_type')) {
            $this->merge([
                'scheme_type' => strtoupper(trim((string) $this->input('scheme_type'))),
            ]);
        }

        if ($this->filled('collection_frequency')) {
            $this->merge([
                'collection_frequency' => strtoupper(trim((string) $this->input('collection_frequency'))),
            ]);
        }

        if (! $this->filled('payment_frequency')) {
            $this->merge([
                'payment_frequency' => strtolower(trim((string) ($this->input('collection_frequency') ?: 'one_time'))),
            ]);
        } else {
            $this->merge([
                'payment_frequency' => strtolower(trim((string) $this->input('payment_frequency'))),
            ]);
        }

        if (! $this->filled('commission_payout_frequency')) {
            $this->merge([
                'commission_payout_frequency' => strtolower((string) ($this->input('payment_frequency') ?: $this->input('collection_frequency') ?: 'one_time')),
            ]);
        } else {
            $this->merge([
                'commission_payout_frequency' => strtolower(trim((string) $this->input('commission_payout_frequency'))),
            ]);
        }

        if (! $this->filled('payout_year')) {
            $this->merge(['payout_year' => 1]);
        }

        if ($this->boolean('is_double')) {
            $this->merge(['interest_rate' => 0.00]);
        }

        if (! $this->filled('code') && $this->filled('name')) {
            $this->merge([
                'code' => DepositScheme::generateSchemeCode(
                    $this->input('scheme_type', 'FD'),
                    $this->input('name', ''),
                    $this->input('tenure', 1),
                    $this->input('tenure_unit', 'YEARS')
                ),
            ]);
        } elseif ($this->filled('code')) {
            $this->merge([
                'code' => strtoupper(trim((string) $this->input('code'))),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $isUpdate = $this->filled('deposit_scheme_id');
        $ignoreId = $isUpdate ? (int) $this->deposit_scheme_id : null;

        return [
            'deposit_scheme_id' => ['nullable', 'integer', 'exists:deposit_schemes,id'],
            'action_mode' => ['nullable', 'string', 'in:create_new,update_existing'],
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:30', Rule::unique('deposit_schemes', 'code')->ignore($ignoreId)],
            'scheme_type_id' => ['nullable', 'integer', 'exists:scheme_types,id'],
            'scheme_type' => ['nullable', 'string', 'max:50'],
            'collection_frequency' => ['nullable', 'string', Rule::in(array_keys(DepositScheme::getCollectionFrequencies()))],
            'payment_frequency' => ['nullable', 'string', Rule::in(array_map(fn (PaymentFrequency $f) => $f->value, PaymentFrequency::cases()))],
            'commission_payout_frequency' => ['nullable', 'string', Rule::in(array_map(fn (PaymentFrequency $f) => $f->value, PaymentFrequency::cases()))],
            'interest_payout_frequency' => ['nullable', 'string', 'max:50'],
            'is_double' => ['nullable', 'boolean'],
            'interest_rate' => ['required', 'numeric', 'min:0', 'max:100', 'regex:/^\d+(\.\d{1,2})?$/'],
            'senior_citizen_extra_rate' => ['nullable', 'numeric', 'min:0', 'max:10', 'regex:/^\d+(\.\d{1,2})?$/'],
            'tenure' => ['required', 'integer', 'min:1', 'max:1200'],
            'tenure_unit' => ['required', 'string', Rule::in([
                DepositScheme::TENURE_DAYS,
                DepositScheme::TENURE_MONTHS,
                DepositScheme::TENURE_YEARS,
            ])],
            'min_amount' => ['nullable', 'numeric', 'min:0'],
            'max_amount' => ['nullable', 'numeric', 'gte:min_amount'],
            'status' => ['required', 'string', Rule::in([
                DepositScheme::STATUS_ACTIVE,
                DepositScheme::STATUS_INACTIVE,
            ])],
            'promotion_target_percentage' => ['nullable', 'numeric', 'min:0', 'max:100', 'regex:/^\d+(\.\d{1,2})?$/'],
            'description' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:500'],

            // Dynamic ranks validation (supports per-year commissions)
            'payout_year' => ['nullable', 'integer', 'min:1', 'max:50'],
            'ranks' => ['required', 'array'],
            'ranks.*.rank_id' => ['required', 'integer', 'exists:ranks,id'],
            'ranks.*.is_eligible' => ['nullable', 'boolean'],
            'ranks.*.commission_percentage' => ['nullable', 'numeric', 'min:0', 'max:100', 'regex:/^\d+(\.\d{1,2})?$/'],
            'ranks.*.spot_commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'ranks.*.spot_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'ranks.*.regular_commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'years_data' => ['nullable', 'string'],
            'tenure_rates' => ['nullable', 'array'],
            'tenure_rates.*.tenure' => ['nullable', 'integer', 'min:1'],
            'tenure_rates.*.tenure_unit' => ['nullable', 'string'],
            'tenure_rates.*.interest_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tenure_rates.*.senior_citizen_extra_rate' => ['nullable', 'numeric', 'min:0', 'max:10'],
        ];
    }

    /**
     * Custom validation messages.
     */
    public function messages(): array
    {
        return [
            'code.unique' => 'The FD Scheme Code has already been taken. Scheme codes must be unique.',
            'interest_rate.regex' => 'Interest rate must be a valid number with at most 2 decimal places.',
            'senior_citizen_extra_rate.regex' => 'Senior citizen extra rate must be a valid number with at most 2 decimal places.',
            'senior_citizen_extra_rate.min' => 'Senior citizen extra rate cannot be negative.',
            'senior_citizen_extra_rate.max' => 'Senior citizen extra rate cannot exceed 10%.',
            'ranks.*.commission_percentage.regex' => 'Rank commission percentage must have at most 2 decimal places.',
            'ranks.*.commission_percentage.min' => 'Commission percentage cannot be negative.',
            'ranks.*.commission_percentage.max' => 'Individual commission percentage cannot exceed 100%.',
            'promotion_target_percentage.regex' => 'Promotion target credit percentage must have at most 2 decimal places.',
            'promotion_target_percentage.min' => 'Promotion target credit percentage cannot be negative.',
            'promotion_target_percentage.max' => 'Promotion target credit percentage cannot exceed 100%.',
            'max_amount.gte' => 'Maximum deposit amount must be greater than or equal to minimum amount.',
        ];
    }

    /**
     * Configure additional validator checks for multi-year JSON schedules and combined commission caps.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $rawYearsData = $this->input('years_data');
            if ($rawYearsData !== null && $rawYearsData !== '') {
                try {
                    FdCommissionSchemeService::validateYearsDataPayload($rawYearsData);
                } catch (ValidationException $e) {
                    foreach ($e->errors() as $field => $messages) {
                        foreach ($messages as $message) {
                            $validator->errors()->add($field, $message);
                        }
                    }
                }

                return;
            }

            $ranks = $this->input('ranks');
            if (! is_array($ranks) || $validator->errors()->hasAny(['ranks.*.commission_percentage', 'ranks.*.regular_commission_rate', 'ranks.*.spot_commission_rate', 'ranks.*.spot_pct'])) {
                return;
            }

            try {
                $total = app(FdCommissionSchemeService::class)->calculateTotalCommission($ranks);
                if ($total > 100.00) {
                    $validator->errors()->add('ranks', 'The combined total commission percentage cannot exceed 100.00%.');
                }
            } catch (ValidationException $e) {
                foreach ($e->errors() as $field => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add($field, $message);
                    }
                }
            }
        });
    }
}
