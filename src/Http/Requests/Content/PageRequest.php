<?php

namespace Creopse\Creopse\Http\Requests\Content;

use Creopse\Creopse\Traits\RequestValidationException;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class PageRequest extends FormRequest
{
    use RequestValidationException;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Auth::check();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $seo = [
            'seo' => 'nullable|array:title,description,image,noindex',
            'seo.title' => 'nullable|string|max:2000',
            'seo.description' => 'nullable|string|max:5000',
            'seo.image' => 'nullable|string|max:2000',
            'seo.noindex' => 'nullable|boolean',
        ];

        // A change only sends what it changes
        return $this->isMethod('post') ? ['name' => 'required|string', 'title' => 'required|string', ...$seo] : $seo;
    }
}
