<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

final class Project extends Model
{
    protected $fillable = ['name'];

    protected function casts(): array
    {
        return ['timeline' => 'array', 'timeline_version' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function videos(): HasMany
    {
        return $this->hasMany(Video::class);
    }

    public function clips(): HasManyThrough
    {
        return $this->hasManyThrough(Clip::class, Video::class);
    }
}
