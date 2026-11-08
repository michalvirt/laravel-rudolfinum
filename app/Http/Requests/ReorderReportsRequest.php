<?php

namespace App\Http\Requests;

use App\Models\Report;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReorderReportsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reports' => ['required', 'array'],
            'reports.*' => ['required', 'string', 'distinct'],
        ];
    }

    /**
     * Get the after validation callbacks: the order must list every report exactly once.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $expected = Report::query()->pluck('id')->sort()->values()->all();
                $submitted = collect($this->array('reports'))->sort()->values()->all();

                if ($expected !== $submitted) {
                    $validator->errors()->add('reports', __('validation.reports.order'));
                }
            },
        ];
    }

    /**
     * The ids of the reports in the requested order.
     *
     * @return list<string>
     */
    public function orderedIds(): array
    {
        return array_values(array_map(strval(...), $this->array('reports')));
    }
}
