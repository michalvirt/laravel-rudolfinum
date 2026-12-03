<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Enums\ReportKind;
use App\Enums\ReportStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveReportRequest extends FormRequest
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
     * A posted position is ignored. Status and administrator notes are accepted only from a user who
     * can manage reports, and only when a status is posted. Everyone else cannot change them here.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'kind' => ['required', Rule::enum(ReportKind::class)],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:10000'],
        ];

        if ($this->isMethod('PUT') && $this->user()?->hasPermission(Permission::ManageReports) && $this->exists('status')) {
            $rules['status'] = ['required', Rule::enum(ReportStatus::class)];
            $rules['admin_notes'] = ['nullable', 'string', 'max:10000'];
        }

        return $rules;
    }
}
