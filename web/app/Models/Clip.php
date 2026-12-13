<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Clip extends Model
{
    use HasFactory;

    protected $fillable = [
        'video_id',
        'user_id',
        'path',
        'label',
        'start_seconds',
        'end_seconds',
        'status',
        'review_required',
        'edit_settings',
        'export_status',
        'export_path',
        'export_error',
    ];

    protected function casts(): array
    {
        return [
            'start_seconds' => 'float',
            'end_seconds' => 'float',
            'review_required' => 'boolean',
            'edit_settings' => 'array',
        ];
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
