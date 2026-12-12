<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Clip;
use App\Models\User;

final class ClipPolicy
{
    public function view(User $user, Clip $clip): bool
    {
        return $clip->user_id === $user->id;
    }
}
