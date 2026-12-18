<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:120']];
    }

    public function messages(): array
    {
        return ['name.required' => 'Hãy nhập tên project.', 'name.max' => 'Tên project tối đa 120 ký tự.'];
    }
}
