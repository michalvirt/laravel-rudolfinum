<?php

namespace App\Http\Requests;

use App\Enums\ColorScheme;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateColorSchemeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request: only light and dark can be toggled.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'color_scheme' => ['required', Rule::enum(ColorScheme::class)->only(ColorScheme::toggleable())],
        ];
    }
}
