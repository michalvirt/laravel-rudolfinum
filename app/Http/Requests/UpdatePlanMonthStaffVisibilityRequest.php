<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Models\PlanMonthSetting;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdatePlanMonthStaffVisibilityRequest extends FormRequest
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
            'month' => ['required', 'date_format:Y-m'],
            'visible' => ['required', 'boolean'],
        ];
    }

    /**
     * Get the after validation callbacks: a month whose operators and engineers are shown is published,
     * so only a user who may unpublish a month can hide it again.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || $this->boolean('visible') || $this->user()?->hasPermission(Permission::UnpublishPlanMonth)) {
                    return;
                }

                if (PlanMonthSetting::where('month', $this->input('month'))->where('staff_visible', true)->exists()) {
                    $validator->errors()->add('visible', __('validation.staff_visibility.published'));
                }
            },
        ];
    }
}
