<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class TimelineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:0'],
            'items' => ['present', 'array', 'max:1000'],
            'items.*.type' => ['required', 'in:clip,video'],
            'items.*.id' => ['required', 'integer', 'min:1'],
        ];
    }
}
