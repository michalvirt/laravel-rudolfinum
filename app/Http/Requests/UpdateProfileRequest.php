<?php

namespace App\Http\Requests;

use App\Enums\ColorScheme;
use App\Enums\Locale;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'surname' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()),
            ],
            'phone' => ['nullable', 'string', 'max:255'],
            'color_scheme' => ['required', Rule::enum(ColorScheme::class)],
            'locale' => ['required', Rule::enum(Locale::class)],
        ];
    }
}
