<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(base_path('apps/api/database/migrations'));

        // This is an API with no `password.reset` web route, so the default reset
        // link cannot be built. Point it at the web app instead. The parameter is
        // `reset_token` because `token` already means a staff invitation there.
        ResetPassword::createUrlUsing(fn (object $user, string $token): string => rtrim((string) config('app.frontend_url'), '/').'/?'.http_build_query([
            'reset_token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ]));
    }
}