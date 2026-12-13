<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Highlight;
use App\Models\User;

final class HighlightPolicy
{
    public function view(User $user, Highlight $highlight): bool
    {
        return $user->id === $highlight->user_id;
    }
}
