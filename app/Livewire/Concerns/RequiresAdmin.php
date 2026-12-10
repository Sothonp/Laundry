<?php

namespace App\Livewire\Concerns;

/**
 * Livewire actions are callable endpoints, so admin-only components check the role
 * inside the action itself, on top of the route middleware.
 */
trait RequiresAdmin
{
    protected function admin(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403, 'This area is for admins only.');
    }
}
