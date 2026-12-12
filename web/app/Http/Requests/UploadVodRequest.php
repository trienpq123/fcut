<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UploadVodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'vod' => ['required', 'file', 'mimes:mp4,mov', 'max:2097152'],
        ];
    }

    public function messages(): array
    {
        return [
            'vod.required' => 'Vui lòng chọn một video.',
            'vod.file' => 'File upload không hợp lệ.',
            'vod.mimes' => 'Chỉ nhận video MP4 hoặc MOV.',
            'vod.max' => 'Video tối đa 2GB.',
        ];
    }
}
