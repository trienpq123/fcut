<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Clip;
use App\Services\HighlightService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class CreateHighlightRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'clip_ids' => ['required', 'array', 'min:2', 'max:'.HighlightService::MAX_CLIPS],
            'clip_ids.*' => ['required', 'integer', 'distinct'],
            'order' => ['required', 'array'],
            'order.*' => ['required', 'integer', 'min:1', 'max:'.HighlightService::MAX_CLIPS],
        ];
    }

    public function messages(): array
    {
        return [
            'clip_ids.required' => 'Hãy chọn ít nhất hai clip để ghép.',
            'clip_ids.min' => 'Highlight cần ít nhất hai clip.',
            'clip_ids.max' => 'Mỗi highlight tối đa 20 clip trong MVP.',
            'clip_ids.*.distinct' => 'Clip không được chọn lặp lại.',
            'clip_ids.*.integer' => 'Danh sách clip không hợp lệ.',
            'order.required' => 'Cần có thứ tự clip.',
            'order.*.integer' => 'Thứ tự clip phải là số nguyên.',
            'order.*.min' => 'Thứ tự clip phải bắt đầu từ 1.',
        ];
    }

    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $ids = array_map('intval', (array) $this->input('clip_ids', []));
            if (count($ids) < 2) {
                return;
            }
            $owned = Clip::query()->whereIn('id', $ids)->where('user_id', $this->user()->id)->count();
            if ($owned !== count($ids)) {
                $validator->errors()->add('clip_ids', 'Có clip không thuộc tài khoản hiện tại hoặc không còn tồn tại.');
            }
            foreach ($ids as $id) {
                if (! array_key_exists((string) $id, (array) $this->input('order', []))) {
                    $validator->errors()->add('order', 'Thiếu thứ tự cho một clip đã chọn.');
                    break;
                }
            }
        });
    }
}
