<?php

namespace Creopse\Creopse\Http\Requests\Access;

use Creopse\Creopse\Enums\AccessGuard;
use Creopse\Creopse\Traits\RequestValidationException;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class RoleRequest extends FormRequest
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
        $guard = $this->input('guard_name');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles', 'name')->where('guard_name', $guard)->ignore($this->route('role')),
            ],
            'display_name' => 'required|string',
            'description' => 'sometimes|nullable|string',
            'guard_name' => ['required', Rule::enum(AccessGuard::class)],
            'permissions' => 'sometimes|nullable|array',
            'permissions.*.name' => ['required', 'string', Rule::exists('permissions', 'name')->where('guard_name', $guard)],
        ];
    }
}
