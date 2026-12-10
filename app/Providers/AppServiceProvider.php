<?php

namespace App\Providers;

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // The test suite fails on lazy-loading (N+1 queries) so they get fixed; at runtime it is only a slowdown.
        Model::preventLazyLoading($this->app->environment('testing'));

        // Livewire update requests must re-check the role and the "active" flag, not just the first page load.
        Livewire::addPersistentMiddleware([EnsureAdmin::class, EnsureUserIsActive::class]);
    }
}
