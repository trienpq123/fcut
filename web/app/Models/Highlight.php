<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Highlight extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'clip_ids',
        'status',
        'output_path',
        'error_message',
    ];

    protected function casts(): array
    {
        return ['clip_ids' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
