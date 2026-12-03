<?php

namespace App\Http\Requests;

use App\Enums\SalaryPaymentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SalaryPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'employee_id'         => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'period_month'        => ['required', 'integer', 'min:1', 'max:12'],
            'period_year'         => ['required', 'integer', 'min:2000', 'max:2100'],
            'period_start'        => ['nullable', 'date'],
            'period_end'          => ['nullable', 'date', 'after_or_equal:period_start'],
            'amount'              => ['required', 'numeric', 'min:0'],
            'base_amount'         => ['nullable', 'numeric', 'min:0'],
            'deductions'          => ['nullable', 'numeric', 'min:0'],
            'reimbursements'      => ['nullable', 'numeric', 'min:0'],
            'calculation_notes'   => ['nullable', 'string', 'max:5000'],
            'payment_date'        => ['required', 'date'],
            'payment_method'      => ['nullable', 'string', 'max:100'],
            'status'              => ['required', Rule::enum(SalaryPaymentStatus::class)],
            'notes'               => ['nullable', 'string', 'max:5000'],
            'reimburse_expense_ids' => ['nullable', 'array'],
            'reimburse_expense_ids.*' => ['integer'],
        ];
    }

    public function prepareForValidation(): void
    {
        if ($this->has('base_amount') && $this->input('base_amount') === '') {
            $this->merge(['base_amount' => null]);
        }
        if ($this->has('deductions') && $this->input('deductions') === '') {
            $this->merge(['deductions' => null]);
        }
        if ($this->has('reimbursements') && $this->input('reimbursements') === '') {
            $this->merge(['reimbursements' => null]);
        }
    }
}
