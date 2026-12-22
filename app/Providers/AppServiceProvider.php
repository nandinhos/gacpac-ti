<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // Token de usuário desativado deixa de valer e é apagado
        Sanctum::authenticateAccessTokensUsing(function (PersonalAccessToken $token, bool $isValid): bool {
            if ($token->tokenable?->is_active === false) {
                $token->delete();

                return false;
            }

            return $isValid;
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Bridge $this->authorize('permission.name') to Spatie permissions.
        // Uses hasPermissionTo() (never $user->can(): that re-enters Gate
        // and recurses until memory exhaustion). Returns null (not false)
        // when the permission is missing/denied so policy-based checks
        // like authorize('update', $item) still resolve.
        Gate::before(function ($user, string $ability) {
            if (! method_exists($user, 'hasRole')) {
                return null;
            }

            if ($user->hasRole('admin')) {
                return true;
            }

            try {
                $r = $user ? $user->hasPermissionTo($ability) : 'nouser';
                logger()->info('GATEDBG2', ['uid' => $user?->getKey(), 'cls' => $user ? get_class($user) : null, 'a' => $ability, 'r' => $r]);

                return $r === true ? true : null;
            } catch (PermissionDoesNotExist) {
                logger()->warning('GATEDBG2-MISSING', ['a' => $ability]);

                return null;
            }
        });
    }
}
