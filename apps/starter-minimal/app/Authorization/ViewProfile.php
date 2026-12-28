<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Models\User;

final class ViewProfile
{
    public function __invoke(User $user, int $profileId): bool
    {
        return $user->id === $profileId;
    }
}
