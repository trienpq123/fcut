<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Video extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'project_id',
        'original_name',
        'stored_path',
        'status',
        'error_message',
        'event_count',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function clips(): HasMany
    {
        return $this->hasMany(Clip::class);
    }
}
