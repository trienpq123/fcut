<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Clip;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class ExportClipRequest extends FormRequest
{
    public function authorize(): bool
    {
        $clip = $this->route('clip');

        return $clip instanceof Clip && Gate::allows('update', $clip);
    }

    public function rules(): array
    {
        return [];
    }
}
