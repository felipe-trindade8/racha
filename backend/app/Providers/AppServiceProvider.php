<?php

namespace App\Providers;

use App\Enums\RoleEnum;
use App\Models\User;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The documentation routes are declared in routes/api.php.
        Scramble::ignoreDefaultRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Administrators bypass every gate and policy check. Feature epics only
        // need to author policy methods for the non-administrator (player)
        // rules; administrator access is granted here once and for all.
        Gate::before(function (User $user): ?bool {
            return $user->role === RoleEnum::Administrator ? true : null;
        });

        // Explicit ability for route- or controller-level administrator checks
        // that are not tied to a specific model policy.
        Gate::define('administrator', function (User $user): bool {
            return $user->role === RoleEnum::Administrator;
        });

        // Group the documented endpoints by feature, i.e. the controller's
        // folder under Api\V1 (controllers at its root use their own name).
        Scramble::resolveTagsUsing(fn (RouteInfo $route): array => [
            Str::of($route->className())
                ->after('Api\\V1\\')
                ->before('\\')
                ->before('Controller')
                ->toString(),
        ]);
    }
}
