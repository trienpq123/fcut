<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Clip;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

final class ClipEditorRequest extends FormRequest
{
    public function authorize(): bool
    {
        $clip = $this->route('clip');

        return $clip instanceof Clip && Gate::allows('update', $clip);
    }

    public function rules(): array
    {
        return [
            'caption' => ['nullable', 'string', 'max:72'],
            // No music asset is committed yet; "none" is the only honest option.
            'music' => ['required', 'in:none'],
            'slow_mo' => ['sometimes', 'boolean'],
            'trim_start' => ['required', 'numeric', 'min:0'],
            'trim_end' => ['nullable', 'numeric', 'min:0'],
            'color' => ['required', 'in:giat-giat,cinematic'],
            'layout' => ['required', 'in:original,blur_16x9,large_16x9'],
        ];
    }

    public function messages(): array
    {
        return [
            'caption.max' => 'Caption tối đa 72 ký tự để không che HUD.',
            'music.in' => 'Chưa có tài sản nhạc hợp lệ; hãy để Không dùng nhạc.',
            'music.required' => 'Hãy chọn trạng thái nhạc.',
            'trim_start.required' => 'Cần có mốc bắt đầu.',
            'trim_start.numeric' => 'Mốc bắt đầu phải là số giây.',
            'trim_start.min' => 'Mốc bắt đầu không được âm.',
            'trim_end.numeric' => 'Mốc kết thúc phải là số giây.',
            'trim_end.min' => 'Mốc kết thúc không được âm.',
            'color.in' => 'Màu preset không hợp lệ.',
            'layout.in' => 'Bố cục không hợp lệ.',
        ];
    }

    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $clip = $this->route('clip');
            if (! $clip instanceof Clip) {
                return;
            }
            $duration = max(0.0, (float) $clip->end_seconds - (float) $clip->start_seconds);
            $start = (float) $this->input('trim_start', 0);
            $end = $this->input('trim_end');
            if ($start >= $duration) {
                $validator->errors()->add('trim_start', 'Mốc bắt đầu phải nằm trong thời lượng clip.');
            }
            if ($end !== null && $end !== '' && (float) $end <= $start) {
                $validator->errors()->add('trim_end', 'Mốc kết thúc phải lớn hơn mốc bắt đầu.');
            }
            if ($end !== null && $end !== '' && (float) $end > $duration) {
                $validator->errors()->add('trim_end', 'Mốc kết thúc vượt thời lượng clip.');
            }
        });
    }
}
