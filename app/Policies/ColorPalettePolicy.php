<?php

namespace App\Policies;

use App\Models\ColorPalette;
use App\Models\User;

class ColorPalettePolicy
{
    public function view(User $user, ColorPalette $palette): bool
    {
        return $user->id === $palette->user_id;
    }

    public function update(User $user, ColorPalette $palette): bool
    {
        return $user->id === $palette->user_id;
    }

    public function delete(User $user, ColorPalette $palette): bool
    {
        return $user->id === $palette->user_id;
    }
}
