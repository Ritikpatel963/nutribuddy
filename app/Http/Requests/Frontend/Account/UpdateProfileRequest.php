<?php
namespace App\Http\Requests\Frontend\Account;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool { return $this->user() !== null; }
    public function rules(): array
    {
        return [
            'first_name' => 'required|string|max:255', 'last_name' => 'nullable|string|max:255',
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user()?->id)],
            'phone' => 'nullable|string|max:20', 'dob' => 'nullable|date', 'gender' => 'nullable|string',
            'bio' => 'nullable|string|max:1000', 'avatar' => 'nullable|image|max:5120',
        ];
    }
}
