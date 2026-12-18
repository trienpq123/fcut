<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ProjectVideoUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // PHP accepts at most 2 GB per request (docker/php/uploads.ini), so
        // several files together must also stay under 2 GB.
        return [
            'vods' => ['required', 'array', 'min:1', 'max:10'],
            'vods.*' => ['required', 'file', 'mimes:mp4,mov', 'max:2097152'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'vods.required' => 'Chọn ít nhất một video.',
            'vods.max' => 'Mỗi lần upload tối đa 10 video.',
            'vods.*.mimes' => 'Chỉ nhận video MP4 hoặc MOV.',
            'vods.*.max' => 'Mỗi video tối đa 2GB.',
        ];
    }
}
